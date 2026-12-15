<?php

namespace Tests\Feature;

use App\Contracts\SignagePublisher;
use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Jobs\ExpireContentJob;
use App\Jobs\PublishScheduleJob;
use App\Jobs\UnpublishScheduleJob;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Services\ContentWorkflowService;
use App\Services\Signage\FakePublisher;
use App\Services\SystemActor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignagePublisherJobsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $operator;

    private ContentWorkflowService $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::role('pengaju')->firstOrFail();
        $this->operator = User::role('operator')->firstOrFail();
        $this->workflow = app(ContentWorkflowService::class);
        config(['signage.driver' => 'fake']);
        $this->app->forgetInstance(SignagePublisher::class);
    }

    public function test_fake_driver_resolves_fake_publisher(): void
    {
        $this->assertInstanceOf(FakePublisher::class, app(SignagePublisher::class));
    }

    public function test_publish_job_persists_each_id_and_publishes_content(): void
    {
        $schedule = $this->schedule();
        (new PublishScheduleJob($schedule->id))->handle(app(SignagePublisher::class), $this->workflow);

        $this->assertSame('fake-media-'.$schedule->contentRequest->mediaAssets()->first()->id, $schedule->contentRequest->mediaAssets()->first()->fresh()->xibo_media_id);
        $schedule->refresh();
        $this->assertSame('fake-layout-'.$schedule->id, $schedule->xibo_layout_id);
        $this->assertSame('fake-event-'.$schedule->id, $schedule->xibo_event_id);
        $this->assertSame(SyncStatus::Synced, $schedule->sync_status);
        $this->assertNotNull($schedule->published_at);
        $this->assertSame(ContentStatus::Published, $schedule->contentRequest->fresh()->status);
    }

    public function test_publish_failure_keeps_completed_ids_and_retry_continues_from_failed_step(): void
    {
        $schedule = $this->schedule();
        $publisher = \Mockery::mock(SignagePublisher::class);
        $publisher->shouldReceive('uploadMedia')->once()->andReturn('kept-media');
        $publisher->shouldReceive('createLayout')->twice()->andReturnUsing(function (): string {
            static $calls = 0;
            if (++$calls === 1) {
                throw new \RuntimeException('layout failure');
            }

            return 'done-layout';
        });
        $publisher->shouldReceive('scheduleEvent')->once()->andReturn('done-event');
        $this->app->instance(SignagePublisher::class, $publisher);

        try {
            (new PublishScheduleJob($schedule->id))->handle($publisher, $this->workflow);
            $this->fail('Expected publisher exception.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('layout failure', $exception->getMessage());
        }
        $schedule->refresh();
        $this->assertSame('kept-media', $schedule->contentRequest->mediaAssets()->first()->fresh()->xibo_media_id);
        $this->assertSame(SyncStatus::Failed, $schedule->sync_status);
        $this->assertSame('layout failure', $schedule->last_error);

        (new PublishScheduleJob($schedule->id))->handle($publisher, $this->workflow);
        $schedule->refresh();
        $this->assertSame('done-layout', $schedule->xibo_layout_id);
        $this->assertSame('done-event', $schedule->xibo_event_id);
    }

    public function test_unpublish_job_is_idempotent(): void
    {
        $schedule = $this->schedule();
        $schedule->update(['xibo_event_id' => 'event-1', 'sync_status' => SyncStatus::Synced]);
        $publisher = \Mockery::mock(SignagePublisher::class);
        $publisher->shouldReceive('unpublishEvent')->once()->withArgs(fn (Schedule $given): bool => $given->id === $schedule->id);
        (new UnpublishScheduleJob($schedule->id))->handle($publisher);
        (new UnpublishScheduleJob($schedule->id))->handle($publisher);
        $this->assertSame(SyncStatus::Cancelled, $schedule->fresh()->sync_status);
        $this->assertNull($schedule->fresh()->last_error);
    }

    public function test_expire_job_expires_only_published_content_past_end_at(): void
    {
        $expired = $this->publishedSchedule(now()->subMinute());
        $future = $this->publishedSchedule(now()->addHour());
        (new ExpireContentJob)->handle($this->workflow);
        $this->assertSame(ContentStatus::Expired, $expired->contentRequest->fresh()->status);
        $this->assertSame(SyncStatus::Cancelled, $expired->fresh()->sync_status);
        $this->assertSame(ContentStatus::Published, $future->contentRequest->fresh()->status);
    }

    private function schedule(): Schedule
    {
        $request = ContentRequest::query()->create([
            'user_id' => $this->owner->id,
            'title' => 'Test content',
            'status' => ContentStatus::Approved,
            'requested_start_at' => now()->addDay(),
            'requested_end_at' => now()->addDays(2),
        ]);
        MediaAsset::query()->create([
            'content_request_id' => $request->id,
            'type' => 'image',
            'original_name' => 'poster.png',
            'path' => 'content/poster.png',
            'mime' => 'image/png',
            'size_bytes' => 100,
            'checksum_sha256' => str_repeat('a', 64),
        ]);

        return $this->workflow->schedule($request, $this->operator, Screen::query()->create(['name' => 'Screen']), now()->addDay(), now()->addDays(2));
    }

    private function publishedSchedule($endAt): Schedule
    {
        $schedule = $this->schedule();
        $this->workflow->publish($schedule->contentRequest->fresh(), SystemActor::instance());
        $schedule->update(['end_at' => $endAt, 'sync_status' => SyncStatus::Synced]);

        return $schedule->fresh();
    }
}
