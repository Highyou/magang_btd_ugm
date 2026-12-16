<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Events\ContentStatusChanged;
use App\Events\ScheduleSyncChanged;
use App\Jobs\CloseStaleRevisionJob;
use App\Jobs\ExpireContentJob;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Services\ContentWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class BroadcastingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_content_statuses_dispatch_events_to_the_expected_audience_only(): void
    {
        Event::fake([ContentStatusChanged::class, ScheduleSyncChanged::class]);

        foreach ([ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested] as $status) {
            $owner = $this->userWithRole('pengaju');
            $request = ContentRequest::factory()->create(['user_id' => $owner->id]);
            $request->update(['status' => $status]);

            $expected = match ($status) {
                ContentStatus::Submitted => ['private-role.approver'],
                ContentStatus::Approved => ['private-users.'.$owner->id, 'private-role.operator'],
                default => ['private-users.'.$owner->id],
            };

            Event::assertDispatched(ContentStatusChanged::class, fn (ContentStatusChanged $event): bool => $event->contentRequest->id === $request->id
                && array_map(fn ($channel) => $channel->name, $event->broadcastOn()) === $expected);
        }
    }

    public function test_other_content_statuses_do_not_dispatch_events(): void
    {
        foreach ([ContentStatus::Draft, ContentStatus::Scheduled, ContentStatus::Published, ContentStatus::Expired, ContentStatus::Cancelled] as $status) {
            $request = ContentRequest::factory()->create(['status' => ContentStatus::Approved]);
            Event::fake([ContentStatusChanged::class]);
            $request->update(['status' => $status]);
            Event::assertNotDispatched(ContentStatusChanged::class);
        }
    }

    public function test_schedule_sync_changes_broadcast_only_synced_or_failed(): void
    {
        Event::fake([ContentStatusChanged::class, ScheduleSyncChanged::class]);

        foreach ([SyncStatus::Synced, SyncStatus::Failed] as $status) {
            $schedule = Schedule::factory()->create();
            $schedule->update(['sync_status' => $status]);
            Event::assertDispatched(ScheduleSyncChanged::class, fn (ScheduleSyncChanged $event): bool => $event->schedule->id === $schedule->id
                && array_map(fn ($channel) => $channel->name, $event->broadcastOn()) === ['private-role.operator']);
        }

        $schedule = Schedule::factory()->create();
        $schedule->update(['sync_status' => SyncStatus::Cancelled]);
        Event::assertDispatchedTimes(ScheduleSyncChanged::class, 2);
    }

    public function test_channel_authorization_checks_ownership_and_roles(): void
    {
        $ownerA = $this->userWithRole('pengaju');
        $ownerB = $this->userWithRole('pengaju');
        $approver = $this->userWithRole('approver');
        $operator = $this->userWithRole('operator');

        $channels = app(BroadcastManager::class)->getChannels();
        $authorize = fn (string $channel, User $user, int $id = 0): bool => $channels->get($channel)($user, $id);

        $this->assertFalse($authorize('users.{id}', $ownerB, $ownerA->id));
        $this->assertTrue($authorize('role.approver', $approver));
        $this->assertTrue($authorize('role.operator', $operator));
        $this->assertFalse($authorize('role.approver', $ownerB));
        $this->assertFalse($authorize('role.operator', $ownerB));

        $unownedApplicant = $this->userWithRole('pengaju');
        $this->assertTrue($authorize('users.{id}', $unownedApplicant, $unownedApplicant->id));
    }

    public function test_broadcast_events_are_queued_after_commit_and_expose_minimal_payload(): void
    {
        foreach ([ContentStatusChanged::class, ScheduleSyncChanged::class] as $eventClass) {
            $this->assertTrue(is_subclass_of($eventClass, ShouldBroadcast::class));
            $this->assertTrue(is_subclass_of($eventClass, ShouldDispatchAfterCommit::class));
            $this->assertFalse(is_subclass_of($eventClass, ShouldBroadcastNow::class));
        }

        $request = ContentRequest::factory()->create(['title' => 'Judul aman', 'status' => ContentStatus::Approved]);
        $event = new ContentStatusChanged($request);
        $this->assertSame(['id', 'judul', 'status'], array_keys($event->broadcastWith()));
        $this->assertSame(['id' => $request->id, 'judul' => 'Judul aman', 'status' => 'approved'], $event->broadcastWith());

        $schedule = Schedule::factory()->create(['content_request_id' => $request->id, 'sync_status' => SyncStatus::Synced]);
        $scheduleEvent = new ScheduleSyncChanged($schedule);
        $this->assertSame(['id', 'judul', 'status'], array_keys($scheduleEvent->broadcastWith()));
    }

    public function test_expire_and_stale_revision_jobs_do_not_broadcast_statuses_outside_the_notification_scope(): void
    {
        Event::fake([ContentStatusChanged::class, ScheduleSyncChanged::class]);

        $request = ContentRequest::factory()->create(['status' => ContentStatus::Published]);
        Schedule::factory()->create(['content_request_id' => $request->id, 'screen_id' => Screen::factory()->create()->id, 'end_at' => now()->subMinute(), 'sync_status' => SyncStatus::Synced]);
        app(ExpireContentJob::class)->handle(app(ContentWorkflowService::class));
        $this->assertSame(ContentStatus::Expired, $request->fresh()->status);

        $stale = ContentRequest::factory()->create(['status' => ContentStatus::RevisionRequested, 'revision_requested_at' => now()->subDays(8)]);
        app(CloseStaleRevisionJob::class)->handle(app(ContentWorkflowService::class));
        $this->assertSame(ContentStatus::Cancelled, $stale->fresh()->status);

        Event::assertNotDispatched(ContentStatusChanged::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
