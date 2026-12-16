<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Jobs\CloseStaleRevisionJob;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use App\Services\SystemActor;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class CloseStaleRevisionJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 12:00:00', 'Asia/Jakarta');
        config(['content.revision_autoclose_days' => 7]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_closes_revision_requested_content_past_the_configured_age(): void
    {
        $request = $this->revisionRequested(now()->subDays(8));

        (new CloseStaleRevisionJob)->handle(app(ContentWorkflowService::class));

        $this->assertSame(ContentStatus::Cancelled, $request->fresh()->status);
    }

    public function test_does_not_close_revision_requested_content_before_the_configured_age(): void
    {
        $request = $this->revisionRequested(now()->subDays(6));
        $workflow = Mockery::mock(ContentWorkflowService::class);
        $workflow->shouldReceive('closeStaleRevision')->never();
        Log::shouldReceive('error')->never();

        (new CloseStaleRevisionJob)->handle($workflow);

        $this->assertSame(ContentStatus::RevisionRequested, $request->fresh()->status);
    }

    public function test_does_not_touch_other_statuses(): void
    {
        $submitted = ContentRequest::factory()->submitted()->create(['revision_requested_at' => now()->subDays(8)]);
        $approved = ContentRequest::factory()->approved()->create(['revision_requested_at' => now()->subDays(8)]);

        (new CloseStaleRevisionJob)->handle(app(ContentWorkflowService::class));

        $this->assertSame(ContentStatus::Submitted, $submitted->fresh()->status);
        $this->assertSame(ContentStatus::Approved, $approved->fresh()->status);
    }

    public function test_continues_after_one_record_fails(): void
    {
        $first = $this->revisionRequested(now()->subDays(8));
        $second = $this->revisionRequested(now()->subDays(8));
        $workflow = Mockery::mock(ContentWorkflowService::class);
        $workflow->shouldReceive('closeStaleRevision')->twice()->andReturnUsing(function (ContentRequest $request, SystemActor $actor) use ($first): ContentRequest {
            if ($request->is($first)) {
                throw new \RuntimeException('record failure');
            }

            return app(ContentWorkflowService::class)->closeStaleRevision($request, $actor);
        });
        Log::shouldReceive('error')->once()->withArgs(fn ($message, $context): bool => str_contains($message, 'Failed to close stale revision') && $context['content_request_id'] === $first->id);

        (new CloseStaleRevisionJob)->handle($workflow);

        $this->assertSame(ContentStatus::RevisionRequested, $first->fresh()->status);
        $this->assertSame(ContentStatus::Cancelled, $second->fresh()->status);
    }

    public function test_job_is_idempotent_when_run_twice(): void
    {
        $request = $this->revisionRequested(now()->subDays(8));
        $job = new CloseStaleRevisionJob;

        $job->handle(app(ContentWorkflowService::class));
        $job->handle(app(ContentWorkflowService::class));

        $this->assertSame(ContentStatus::Cancelled, $request->fresh()->status);
        $this->assertSame(1, Activity::query()->where('subject_id', $request->id)->where('description', 'like', '%cancelled%')->count());
    }

    public function test_transition_is_logged_with_system_actor(): void
    {
        $request = $this->revisionRequested(now()->subDays(8));

        (new CloseStaleRevisionJob)->handle(app(ContentWorkflowService::class));

        $activity = Activity::query()->where('subject_id', $request->id)->latest('id')->firstOrFail();
        $this->assertNull($activity->causer_id);
        $this->assertSame('revision_requested', $activity->properties['old_status']);
        $this->assertSame('cancelled', $activity->properties['new_status']);
    }

    private function revisionRequested(Carbon $requestedAt): ContentRequest
    {
        return ContentRequest::factory()->revisionRequested()->create([
            'revision_requested_at' => $requestedAt,
        ]);
    }
}
