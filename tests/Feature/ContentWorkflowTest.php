<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Screen;
use App\Models\User;
use App\Services\ContentWorkflowService;
use App\Services\SystemActor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ContentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $approver;

    private User $admin;

    private ContentWorkflowService $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('pengaju');
        $this->approver = User::factory()->create();
        $this->approver->assignRole('approver');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->workflow = app(ContentWorkflowService::class);
    }

    public function test_owner_can_submit_complete_draft_and_activity_is_logged(): void
    {
        $request = $this->request();

        $this->workflow->submit($request, $this->owner);

        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        $activity = Activity::query()->latest('id')->firstOrFail();
        $this->assertSame($this->owner->id, $activity->causer_id);
        $this->assertSame('draft', $activity->properties['old_status']);
        $this->assertSame('submitted', $activity->properties['new_status']);
    }

    public function test_non_owner_cannot_submit(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->workflow->submit($this->request(), $this->approver);
    }

    public function test_submit_requires_title_and_active_media(): void
    {
        $request = $this->request(['title' => '']);
        $this->expectException(ValidationException::class);
        $this->workflow->submit($request, $this->owner);
    }

    public function test_approver_can_start_review_and_only_reviewer_can_decide(): void
    {
        $request = $this->submittedRequest();
        $this->workflow->startReview($request, $this->approver);
        $this->assertSame($this->approver->id, $request->fresh()->reviewed_by);

        $otherApprover = User::factory()->create();
        $otherApprover->assignRole('approver');
        $this->expectException(AuthorizationException::class);
        $this->workflow->approve($request->fresh(), $otherApprover);
    }

    public function test_review_cannot_be_started_by_wrong_role_or_owner(): void
    {
        $request = $this->submittedRequest();
        try {
            $this->workflow->startReview($request, $this->owner);
            $this->fail('Owner must not start review.');
        } catch (AuthorizationException) {
            $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        }
    }

    public function test_only_reviewer_or_admin_can_release_review(): void
    {
        $request = $this->submittedRequest();
        $this->workflow->startReview($request, $this->approver);
        $this->workflow->releaseReview($request, $this->admin);

        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        $this->assertNull($request->fresh()->reviewed_by);
    }

    public function test_other_approver_cannot_release_review(): void
    {
        $request = $this->submittedRequest();
        $this->workflow->startReview($request, $this->approver);
        $otherApprover = User::factory()->create();
        $otherApprover->assignRole('approver');

        $this->expectException(AuthorizationException::class);
        $this->workflow->releaseReview($request, $otherApprover);
    }

    public function test_reject_and_revision_require_a_note(): void
    {
        $request = $this->inReviewRequest();
        try {
            $this->workflow->reject($request, $this->approver, '');
            $this->fail('Reject must require a note.');
        } catch (ValidationException) {
            $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
        }

        try {
            $this->workflow->requestRevision($request, $this->approver, ' ');
            $this->fail('Revision request must require a note.');
        } catch (ValidationException) {
            $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
        }
    }

    public function test_reviewer_can_approve_reject_or_request_revision_and_decisions_are_saved(): void
    {
        foreach ([
            ['approve', null, ContentStatus::Approved],
            ['reject', 'Alasan penolakan', ContentStatus::Rejected],
            ['revision', 'Mohon perbaiki', ContentStatus::RevisionRequested],
        ] as [$action, $note, $expected]) {
            $request = $this->inReviewRequest();
            match ($action) {
                'approve' => $this->workflow->approve($request, $this->approver),
                'reject' => $this->workflow->reject($request, $this->approver, $note),
                'revision' => $this->workflow->requestRevision($request, $this->approver, $note),
            };
            $this->assertSame($expected, $request->fresh()->status);
        }
    }

    public function test_owner_can_resubmit_revisions_but_others_cannot(): void
    {
        $request = $this->inReviewRequest();
        $this->workflow->requestRevision($request, $this->approver, 'Perbaiki');
        $this->workflow->submit($request->fresh(), $this->owner);
        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);

        $request2 = $this->inReviewRequest();
        $this->workflow->requestRevision($request2, $this->approver, 'Perbaiki');
        $this->expectException(AuthorizationException::class);
        $this->workflow->submit($request2->fresh(), $this->approver);
    }

    public function test_owner_can_cancel_before_scheduled_but_other_users_cannot(): void
    {
        foreach ([ContentStatus::Draft, ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::RevisionRequested, ContentStatus::Approved] as $status) {
            $request = $this->request(['status' => $status]);
            if ($status === ContentStatus::UnderReview) {
                $request->update(['reviewed_by' => $this->approver->id]);
            }
            $this->workflow->cancel($request->fresh(), $this->owner);
            $this->assertSame(ContentStatus::Cancelled, $request->fresh()->status);
        }

        foreach ([ContentStatus::Scheduled, ContentStatus::Published, ContentStatus::Expired, ContentStatus::Rejected, ContentStatus::Cancelled] as $status) {
            $request = $this->request(['status' => $status]);
            try {
                $this->workflow->cancel($request, $this->owner);
                $this->fail("Owner must not cancel {$status->value}.");
            } catch (\InvalidArgumentException) {
                $this->assertSame($status, $request->fresh()->status);
            }
        }

        $submitted = $this->submittedRequest();
        $this->expectException(AuthorizationException::class);
        $this->workflow->cancel($submitted, $this->approver);
    }

    public function test_illegal_decision_from_submitted_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->workflow->approve($this->submittedRequest(), $this->approver);
    }

    public function test_approval_rounds_increment_on_resubmission(): void
    {
        $request = $this->inReviewRequest();
        $this->workflow->requestRevision($request, $this->approver, 'Perbaiki');
        $this->workflow->submit($request->fresh(), $this->owner);
        $this->workflow->startReview($request->fresh(), $this->approver);
        $this->workflow->reject($request->fresh(), $this->approver, 'Masih kurang');

        $this->assertSame([1, 2], $request->approvals()->orderBy('round')->pluck('round')->all());
    }

    public function test_transition_activity_records_note_and_actor(): void
    {
        $request = $this->inReviewRequest();
        $this->workflow->requestRevision($request, $this->approver, 'Mohon perbaiki');

        $activity = Activity::query()->latest('id')->firstOrFail();
        $this->assertSame($this->approver->id, $activity->causer_id);
        $this->assertSame($request->id, $activity->subject_id);
        $this->assertSame('under_review', $activity->properties['old_status']);
        $this->assertSame('revision_requested', $activity->properties['new_status']);
        $this->assertSame('Mohon perbaiki', $activity->properties['note']);
        $this->assertNotNull($request->fresh()->revision_requested_at);
        $this->assertNotNull($activity->created_at);
    }

    public function test_submit_rejects_end_at_not_after_start(): void
    {
        $request = $this->request([
            'requested_start_at' => now()->addDays(2),
            'requested_end_at' => now()->addDay(),
        ]);

        $this->expectException(ValidationException::class);
        $this->workflow->submit($request, $this->owner);
    }

    public function test_approver_cannot_approve_own_request(): void
    {
        $this->owner->assignRole('approver');
        $request = $this->request(['status' => ContentStatus::Submitted]);

        $this->expectException(AuthorizationException::class);
        $this->workflow->startReview($request, $this->owner);
    }

    public function test_admin_cannot_start_review_or_make_approval_decisions(): void
    {
        $request = $this->submittedRequest();
        try {
            $this->workflow->startReview($request, $this->admin);
            $this->fail('Admin must not start review.');
        } catch (AuthorizationException) {
            $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        }

        $request->update(['status' => ContentStatus::UnderReview, 'reviewed_by' => $this->admin->id]);
        $this->expectException(AuthorizationException::class);
        $this->workflow->approve($request->fresh(), $this->admin);
    }

    public function test_approver_cannot_release_another_reviewers_review(): void
    {
        $request = $this->inReviewRequest();
        $otherApprover = User::factory()->create();
        $otherApprover->assignRole('approver');

        $this->expectException(AuthorizationException::class);
        $this->workflow->releaseReview($request, $otherApprover);
    }

    public function test_cancelled_and_rejected_requests_cannot_be_resubmitted(): void
    {
        foreach ([ContentStatus::Cancelled, ContentStatus::Rejected] as $status) {
            $request = $this->request(['status' => $status]);
            try {
                $this->workflow->submit($request, $this->owner);
                $this->fail("{$status->value} must not be resubmitted.");
            } catch (\InvalidArgumentException) {
                $this->assertSame($status, $request->fresh()->status);
            }
        }
    }

    public function test_approver_cannot_cancel_another_users_request(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->workflow->cancel($this->submittedRequest(), $this->approver);
    }

    public function test_decisions_require_the_active_reviewer_and_clear_review_lock(): void
    {
        $request = $this->inReviewRequest();
        $this->workflow->approve($request, $this->approver);

        $this->assertNull($request->fresh()->reviewed_by);
        $this->expectException(\InvalidArgumentException::class);
        $this->workflow->reject($request->fresh(), $this->approver, 'late decision');
    }

    public function test_non_reviewer_cannot_decide_or_release_review(): void
    {
        $request = $this->inReviewRequest();
        $otherApprover = User::factory()->create();
        $otherApprover->assignRole('approver');

        try {
            $this->workflow->approve($request, $otherApprover);
            $this->fail('Only the reviewer may decide.');
        } catch (AuthorizationException) {
            $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
        }

        $this->expectException(AuthorizationException::class);
        $this->workflow->releaseReview($request, $otherApprover);
    }

    public function test_non_pengaju_owner_cannot_cancel_request(): void
    {
        $this->owner->removeRole('pengaju');

        $this->expectException(AuthorizationException::class);
        $this->workflow->cancel($this->request(), $this->owner);
    }

    public function test_operator_can_schedule_approved_content_with_br016_only(): void
    {
        $this->owner->assignRole('approver');
        $request = $this->inReviewRequest();
        $this->workflow->approve($request, $this->approver);
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $screen = Screen::query()->create(['name' => 'Test screen']);

        $schedule = $this->workflow->schedule($request->fresh(), $operator, $screen, now()->addDays(3), now()->addDays(4));

        $this->assertSame(ContentStatus::Scheduled, $request->fresh()->status);
        $this->assertSame($screen->id, $schedule->screen_id);
        $this->assertSame($operator->id, $schedule->created_by);
    }

    public function test_schedule_rejects_wrong_actor_illegal_status_and_br016_violations(): void
    {
        $request = $this->request(['status' => ContentStatus::Approved]);
        $screen = Screen::query()->create(['name' => 'Test screen']);
        $this->expectException(AuthorizationException::class);
        $this->workflow->schedule($request, $this->approver, $screen, now()->addDay(), now()->addDays(2));
    }

    public function test_schedule_requires_approved_status_and_br016_dates(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $screen = Screen::query()->create(['name' => 'Test screen']);
        $request = $this->request(['status' => ContentStatus::Draft]);
        try {
            $this->workflow->schedule($request, $operator, $screen, now()->addDay(), now()->addDays(2));
            $this->fail('Only approved content may be scheduled.');
        } catch (\InvalidArgumentException) {
            $this->assertSame(ContentStatus::Draft, $request->fresh()->status);
        }

        $request->update(['status' => ContentStatus::Approved]);
        try {
            $this->workflow->schedule($request, $operator, $screen, now()->subMinute(), now()->addDay());
            $this->fail('Schedule cannot start in the past.');
        } catch (ValidationException) {
            $this->assertSame(ContentStatus::Approved, $request->fresh()->status);
        }

        $this->expectException(ValidationException::class);
        $this->workflow->schedule($request, $operator, $screen, now()->addDays(2), now()->addDay());
    }

    public function test_expired_content_can_be_rescheduled_by_operator_without_new_approval(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $screen = Screen::query()->create(['name' => 'Test screen']);
        $request = $this->request(['status' => ContentStatus::Expired]);

        $schedule = $this->workflow->schedule($request, $operator, $screen, now()->addDay(), now()->addDays(2));

        $this->assertSame(ContentStatus::Scheduled, $request->fresh()->status);
        $this->assertNotNull($schedule->id);
    }

    public function test_wrong_actor_and_illegal_status_cannot_schedule_expired_content(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $screen = Screen::query()->create(['name' => 'Test screen']);
        $expired = $this->request(['status' => ContentStatus::Expired]);
        $this->expectException(AuthorizationException::class);
        $this->workflow->schedule($expired, $this->owner, $screen, now()->addDay(), now()->addDays(2));
    }

    public function test_operator_or_system_actor_can_publish_scheduled_content(): void
    {
        $request = $this->request(['status' => ContentStatus::Scheduled]);
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->workflow->publish($request, $operator);
        $this->assertSame(ContentStatus::Published, $request->fresh()->status);
        $this->assertTransitionLogged($request, 'scheduled', 'published', $operator->id);

        $secondRequest = $this->request(['status' => ContentStatus::Scheduled]);
        $this->workflow->publish($secondRequest, SystemActor::instance());
        $this->assertSame(ContentStatus::Published, $secondRequest->fresh()->status);
    }

    public function test_wrong_role_and_null_actor_cannot_publish(): void
    {
        $request = $this->request(['status' => ContentStatus::Scheduled]);
        $this->expectException(AuthorizationException::class);
        $this->workflow->publish($request, $this->approver);
    }

    public function test_null_actor_cannot_publish_when_guest(): void
    {
        $this->assertGuest();
        $this->expectException(\TypeError::class);
        $this->workflow->publish($this->request(['status' => ContentStatus::Scheduled]), null);
    }

    public function test_publish_scheduled_transition_and_illegal_state(): void
    {
        $request = $this->request(['status' => ContentStatus::Scheduled]);
        $this->workflow->publish($request, SystemActor::instance());
        $this->assertSame(ContentStatus::Published, $request->fresh()->status);

        $this->expectException(\InvalidArgumentException::class);
        $this->workflow->publish($this->request(['status' => ContentStatus::Approved]), SystemActor::instance());
    }

    public function test_operator_can_cancel_scheduled_or_published_schedule_back_to_approved(): void
    {
        $operator = $this->userWithRole('operator');
        $screen = Screen::query()->create(['name' => 'Cancel schedule screen']);
        foreach ([ContentStatus::Scheduled, ContentStatus::Published] as $status) {
            $request = $this->request(['status' => ContentStatus::Approved]);
            $schedule = $this->workflow->schedule($request, $operator, $screen, now()->addDays(2), now()->addDays(3));
            if ($status === ContentStatus::Published) {
                $this->workflow->publish($request->fresh(), SystemActor::instance());
            }
            $this->workflow->cancelSchedule($request->fresh(), $operator);
            $this->assertSame(ContentStatus::Approved, $request->fresh()->status);
            $this->assertSame('cancelled', $schedule->fresh()->sync_status->value);
        }
    }

    public function test_wrong_actor_and_illegal_state_cannot_cancel_schedule(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $request = $this->request(['status' => ContentStatus::Published]);
        $this->expectException(AuthorizationException::class);
        $this->workflow->cancelSchedule($request, $this->approver);
    }

    public function test_cannot_cancel_schedule_from_unscheduled_state(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->expectException(\InvalidArgumentException::class);
        $this->workflow->cancelSchedule($this->request(['status' => ContentStatus::Approved]), $operator);
    }

    public function test_job_can_expire_published_content_only(): void
    {
        $request = $this->request(['status' => ContentStatus::Published]);
        $this->workflow->expire($request, SystemActor::instance());
        $this->assertSame(ContentStatus::Expired, $request->fresh()->status);

        $this->expectException(\InvalidArgumentException::class);
        $this->workflow->expire($this->request(['status' => ContentStatus::Scheduled]), SystemActor::instance());
    }

    public function test_null_actor_cannot_call_system_transition_while_unauthenticated(): void
    {
        $this->assertGuest();
        $this->expectException(\TypeError::class);
        $this->workflow->expire($this->request(['status' => ContentStatus::Published]), null);
    }

    public function test_expired_request_can_reschedule_after_old_schedule_is_deactivated(): void
    {
        $operator = $this->userWithRole('operator');
        $screen = Screen::query()->create(['name' => 'Reuse screen']);
        $request = $this->request(['status' => ContentStatus::Approved]);
        $oldSchedule = $this->workflow->schedule($request, $operator, $screen, now()->addDay(), now()->addDays(2));
        $this->workflow->publish($request->fresh(), SystemActor::instance());
        $this->workflow->expire($request->fresh(), SystemActor::instance());

        $this->assertSame('cancelled', $oldSchedule->fresh()->sync_status->value);
        $newSchedule = $this->workflow->schedule($request->fresh(), $operator, $screen, now()->addDays(3), now()->addDays(4));
        $this->assertSame(ContentStatus::Scheduled, $request->fresh()->status);
        $this->assertNotSame($oldSchedule->id, $newSchedule->id);
        $this->assertDatabaseCount('schedules', 2);
    }

    public function test_non_job_actor_cannot_expire_published_content(): void
    {
        $this->expectException(\TypeError::class);
        $this->workflow->expire($this->request(['status' => ContentStatus::Published]), $this->owner);
    }

    public function test_job_closes_revision_after_configured_seven_day_threshold(): void
    {
        config(['content.revision_autoclose_days' => 7]);
        $request = $this->inReviewRequest();
        $this->workflow->requestRevision($request, $this->approver, 'Perbaiki');
        $this->assertNotNull($request->fresh()->revision_requested_at);
        $request->update(['revision_requested_at' => now()->subDays(8)]);
        $this->workflow->closeStaleRevision($request->fresh(), SystemActor::instance());
        $this->assertSame(ContentStatus::Cancelled, $request->fresh()->status);
        $this->assertTransitionLogged($request, 'revision_requested', 'cancelled', null);
    }

    public function test_job_cannot_close_revision_before_seven_days(): void
    {
        config(['content.revision_autoclose_days' => 7]);
        $fresh = $this->request(['status' => ContentStatus::RevisionRequested, 'revision_requested_at' => now()->subDays(6)]);
        $this->expectException(ValidationException::class);
        $this->workflow->closeStaleRevision($fresh, SystemActor::instance());
    }

    public function test_stale_revision_close_rejects_wrong_status_and_user_actor(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->workflow->closeStaleRevision($this->request(['status' => ContentStatus::Draft]), SystemActor::instance());
    }

    public function test_user_cannot_close_stale_revision(): void
    {
        $this->expectException(\TypeError::class);
        $this->workflow->closeStaleRevision($this->request(['status' => ContentStatus::RevisionRequested, 'revision_requested_at' => now()->subDays(8)]), $this->owner);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_every_added_transition_writes_actor_status_and_note_to_activity_log(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $screen = Screen::query()->create(['name' => 'Audit screen']);
        $request = $this->request(['status' => ContentStatus::Approved]);
        $this->workflow->schedule($request, $operator, $screen, now()->addDay(), now()->addDays(2));
        $this->assertTransitionLogged($request, 'approved', 'scheduled', $operator->id);

        $this->workflow->publish($request->fresh(), SystemActor::instance());
        $this->assertTransitionLogged($request, 'scheduled', 'published', null);

        $this->workflow->cancelSchedule($request->fresh(), $operator, 'operator cancel');
        $this->assertTransitionLogged($request, 'published', 'approved', $operator->id, 'operator cancel');
    }

    private function assertTransitionLogged(ContentRequest $request, string $from, string $to, ?int $actorId, ?string $note = null): void
    {
        $activity = Activity::query()->latest('id')->firstOrFail();
        $this->assertSame($request->id, $activity->subject_id);
        $this->assertSame($actorId, $activity->causer_id);
        $this->assertSame($from, $activity->properties['old_status']);
        $this->assertSame($to, $activity->properties['new_status']);
        $this->assertSame($note, $activity->properties['note']);
    }

    private function submittedRequest(): ContentRequest
    {
        $request = $this->request();
        $this->workflow->submit($request, $this->owner);

        return $request->fresh();
    }

    private function inReviewRequest(): ContentRequest
    {
        $request = $this->submittedRequest();
        $this->workflow->startReview($request, $this->approver);

        return $request->fresh();
    }

    private function request(array $attributes = []): ContentRequest
    {
        $request = ContentRequest::query()->create(array_merge([
            'user_id' => $this->owner->id,
            'title' => 'Permintaan konten',
            'status' => ContentStatus::Draft,
            'requested_start_at' => now()->addDay(),
            'requested_end_at' => now()->addDays(2),
        ], $attributes));
        if (($attributes['title'] ?? 'Permintaan konten') !== '') {
            MediaAsset::query()->create([
                'content_request_id' => $request->id,
                'type' => 'image',
                'original_name' => 'poster.png',
                'path' => 'content/poster.png',
                'mime' => 'image/png',
                'size_bytes' => 100,
                'checksum_sha256' => str_repeat('a', 64),
            ]);
        }

        return $request;
    }
}
