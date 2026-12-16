<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Events\ContentStatusChanged;
use App\Events\ScheduleSyncChanged;
use App\Filament\Pages\ReviewQueue;
use App\Filament\Resources\ContentRequestResource;
use App\Filament\Resources\ScheduleResource;
use App\Listeners\SendStatusNotifications;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['queue.default' => 'sync']);
    }

    public function test_status_notifications_go_to_the_matching_users_and_include_a_view_action(): void
    {
        $listener = app(SendStatusNotifications::class);
        $owner = $this->userWithRole('pengaju');
        $otherOwner = $this->userWithRole('pengaju');
        $approver = $this->userWithRole('approver');
        $operator = $this->userWithRole('operator');

        foreach ([ContentStatus::UnderReview, ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested] as $status) {
            $request = ContentRequest::factory()->create(['user_id' => $owner->id, 'title' => 'Judul '.$status->value]);
            $listener->handleContentStatusChanged(new ContentStatusChanged($request->fill(['status' => $status])));
            $this->assertSame(1, $owner->notifications()->count());
            $this->assertSame(0, $otherOwner->notifications()->count());
            $data = $owner->notifications()->latest()->first()->data;
            $this->assertSame('Judul '.$status->value, $data['title']);
            $this->assertStringContainsString($status->getLabel(), $data['body']);
            $this->assertSame('Lihat', $data['actions'][0]['label']);
            $this->assertSame(ContentRequestResource::getUrl('view', ['record' => $request]), $data['actions'][0]['url']);
            $owner->notifications()->delete();
        }

        $submitted = ContentRequest::factory()->submitted()->create(['user_id' => $owner->id]);
        $listener->handleContentStatusChanged(new ContentStatusChanged($submitted));
        $this->assertSame(1, $approver->notifications()->count());
        $this->assertSame(0, $owner->notifications()->count());
        $this->assertSame(ReviewQueue::getUrl(), $approver->notifications()->first()->data['actions'][0]['url']);
        
        $operator->notifications()->delete();
        $approved = ContentRequest::factory()->approved()->create(['user_id' => $owner->id]);
        $listener->handleContentStatusChanged(new ContentStatusChanged($approved));
        $this->assertSame(1, $operator->notifications()->count());

        $operator->notifications()->delete();
        $schedule = Schedule::factory()->create(['content_request_id' => $approved->id, 'sync_status' => SyncStatus::Synced]);
        $listener->handleScheduleSyncChanged(new ScheduleSyncChanged($schedule));
        $this->assertSame(1, $operator->notifications()->count());
        $this->assertSame(ScheduleResource::getUrl('index'), $operator->notifications()->first()->data['actions'][0]['url']);
    }

    public function test_owner_who_is_also_approver_does_not_receive_own_submitted_notification(): void
    {
        $owner = $this->userWithRole('pengaju');
        $owner->assignRole('approver');
        $listener = app(SendStatusNotifications::class);
        $listener->handleContentStatusChanged(new ContentStatusChanged(ContentRequest::factory()->submitted()->create(['user_id' => $owner->id])));
        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_out_of_scope_statuses_do_not_create_notifications(): void
    {
        $listener = app(SendStatusNotifications::class);
        $user = $this->userWithRole('pengaju');
        foreach ([ContentStatus::Draft, ContentStatus::Scheduled, ContentStatus::Published, ContentStatus::Expired, ContentStatus::Cancelled] as $status) {
            $request = ContentRequest::factory()->create(['user_id' => $user->id]);
            $listener->handleContentStatusChanged(new ContentStatusChanged($request->fill(['status' => $status])));
        }
        $this->assertSame(0, $user->notifications()->count());

        $schedule = Schedule::factory()->create(['sync_status' => SyncStatus::Cancelled]);
        $listener->handleScheduleSyncChanged(new ScheduleSyncChanged($schedule));
        $this->assertSame(0, $this->userWithRole('operator')->notifications()->count());
    }

    public function test_panel_enables_database_notifications_with_thirty_second_polling(): void
    {
        $panel = app('filament')->getPanel('admin');
        $this->assertTrue($panel->hasDatabaseNotifications());
        $this->assertSame('30s', $panel->getDatabaseNotificationsPollingInterval());
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        return $user;
    }
}
