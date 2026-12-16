<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Filament\Pages\ReviewQueue;
use App\Filament\Resources\ContentRequestResource\Pages\ListContentRequests;
use App\Models\Approval;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\ContentWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ReviewQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('pengaju');
        $this->approver = User::factory()->create();
        $this->approver->assignRole('approver');
    }

    public function test_approver_can_start_and_approve_review_from_livewire_page(): void
    {
        $request = $this->request();
        Livewire::actingAs($this->approver)->test(ReviewQueue::class)->callTableAction('startReview', $request)->callTableAction('approve', $request);
        $this->assertSame(ContentStatus::Approved, $request->fresh()->status);
        $this->assertDatabaseHas('approvals', ['content_request_id' => $request->id, 'round' => 1, 'decision' => 'approved', 'decided_by' => $this->approver->id]);
    }

    public function test_reject_and_revision_actions_require_indonesian_notes_and_write_approval(): void
    {
        foreach ([['reject', 'rejected'], ['requestRevision', 'revision_requested']] as [$method, $decision]) {
            $request = $this->request();
            Livewire::actingAs($this->approver)->test(ReviewQueue::class)->callTableAction('startReview', $request);
            $action = $method === 'reject' ? 'reject' : 'requestRevision';
            Livewire::actingAs($this->approver)->test(ReviewQueue::class)->callTableAction($action, $request)->assertHasFormErrors(['note']);
            Livewire::actingAs($this->approver)->test(ReviewQueue::class)->callTableAction($action, $request, data: ['note' => 'Catatan yang jelas']);
            $this->assertDatabaseHas('approvals', ['content_request_id' => $request->id, 'round' => 1, 'decision' => $decision, 'note' => 'Catatan yang jelas', 'decided_by' => $this->approver->id]);
        }
    }

    public function test_other_approver_cannot_decide_and_release_is_limited_to_reviewer_or_admin(): void
    {
        $request = $this->request();
        Livewire::actingAs($this->approver)->test(ReviewQueue::class)->call('startReview', $request->id);
        $other = User::factory()->create();
        $other->assignRole('approver');
        Livewire::actingAs($other)->test(ReviewQueue::class)->assertDontSee('Setujui')->call('approve', $request->id)->call('releaseReview', $request->id);
        $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
        Livewire::actingAs($this->approver)->test(ReviewQueue::class)->call('releaseReview', $request->id);
        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        Livewire::actingAs($this->approver)->test(ReviewQueue::class)->call('startReview', $request->id);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Livewire::actingAs($admin)->test(ReviewQueue::class)->call('releaseReview', $request->id);
        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
    }

    public function test_dual_role_owner_cannot_start_or_decide_own_request(): void
    {
        $ownerApprover = User::factory()->create();
        $ownerApprover->assignRole(['pengaju', 'approver']);
        $request = $this->request($ownerApprover);
        Livewire::actingAs($ownerApprover)->test(ReviewQueue::class)->assertDontSee('Mulai review')->call('startReview', $request->id)->call('approve', $request->id);
        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
    }

    public function test_access_is_restricted_to_approver_and_admin_and_queue_shows_submitted_and_reviewing(): void
    {
        $submitted = $this->request();
        $reviewing = $this->request();
        $reviewing->update(['status' => ContentStatus::UnderReview, 'reviewed_by' => $this->approver->id]);
        $this->actingAs($this->owner)->get(route('filament.admin.pages.review-queue'))->assertForbidden();
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        $this->actingAs($operator)->get(route('filament.admin.pages.review-queue'))->assertForbidden();
        Livewire::actingAs($this->approver)->test(ReviewQueue::class)->assertSee($submitted->title)->assertSee($reviewing->title);
    }

    public function test_owner_sees_all_decision_rounds_and_can_resubmit_only_on_revision_status(): void
    {
        $request = $this->request();
        $request->update(['status' => ContentStatus::RevisionRequested]);
        foreach ([1, 2] as $round) {
            Approval::query()->create(['content_request_id' => $request->id, 'round' => $round, 'decision' => 'revision_requested', 'note' => "Catatan putaran {$round}", 'decided_by' => $this->approver->id, 'decided_at' => now()->addSeconds($round)]);
        }
        $this->actingAs($this->owner)->get(route('filament.admin.resources.content-requests.view', $request))->assertOk()->assertSee('Catatan putaran 1')->assertSee('Catatan putaran 2');
        Livewire::actingAs($this->owner)->test(ListContentRequests::class)->assertSee('Kirim ulang')->callTableAction('submit', $request->id);
        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        $this->assertDatabaseHas('approvals', ['content_request_id' => $request->id, 'round' => 2]);

        Livewire::actingAs($this->owner)->test(ListContentRequests::class)->assertDontSee('Kirim ulang');
    }

    public function test_unexpected_failure_is_reported_without_success_and_keeps_note(): void
    {
        $request = $this->request();
        $this->mock(ContentWorkflowService::class, function ($mock): void {
            $mock->shouldReceive('reject')->once()->andThrow(new RuntimeException('Unexpected workflow failure'));
        });
        Exceptions::fake();

        Livewire::actingAs($this->approver)->test(ReviewQueue::class)
            ->set('note', 'Catatan tetap tersimpan')
            ->call('reject', $request->id)
            ->assertSet('note', 'Catatan tetap tersimpan')
            ->assertDontSee('Perubahan review berhasil disimpan.');

        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        $this->assertDatabaseCount('approvals', 0);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_unauthorized_page_access_is_rejected_without_status_or_approval_changes(): void
    {
        $request = $this->request();
        Exceptions::fake();

        $this->actingAs($this->owner)->get(route('filament.admin.pages.review-queue'))->assertForbidden()->assertDontSee('Perubahan review berhasil disimpan.');

        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        $this->assertDatabaseCount('approvals', 0);
        Exceptions::assertNothingReported();
    }

    public function test_expected_stale_review_conflict_shows_danger_notification_without_report(): void
    {
        $request = $this->request();
        Exceptions::fake();
        $page = Livewire::actingAs($this->approver)->test(ReviewQueue::class);
        $page->callTableAction('startReview', $request);
        $page->call('startReview', $request->id);

        $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
        $this->assertDatabaseCount('approvals', 0);
        $page->assertNotified('Aksi tidak dapat dilakukan. Muat ulang antrean untuk melihat status terbaru.');
        Exceptions::assertNothingReported();
    }

    public function test_page_preview_uses_existing_authorized_media_route(): void
    {
        $request = $this->request();
        Storage::disk('media')->put($request->mediaAssets()->first()->path, '\\xFF\\xD8\\xFF'.str_repeat('a', 97));
        $this->actingAs($this->approver)->get(route('media.show', $request->mediaAssets()->first()))->assertOk();
    }

    public function test_queue_filters_by_requester_and_searches_title_without_including_other_statuses(): void
    {
        $ownerRequest = ContentRequest::factory()->submitted()->withMedia()->create([
            'user_id' => $this->owner->id,
            'title' => 'Pameran seni kampus',
        ]);
        $otherUser = User::factory()->create();
        $otherUser->assignRole('pengaju');
        $otherRequest = ContentRequest::factory()->submitted()->withMedia()->create([
            'user_id' => $otherUser->id,
            'title' => 'Seminar teknologi',
        ]);
        $reviewing = ContentRequest::factory()->underReview($this->approver)->withMedia()->create([
            'user_id' => $this->owner->id,
            'title' => 'Pameran budaya',
        ]);
        $approved = ContentRequest::factory()->approved()->withMedia()->create([
            'user_id' => $this->owner->id,
            'title' => 'Pameran yang disetujui',
        ]);

        Livewire::actingAs($this->approver)->test(ReviewQueue::class)
            ->assertSee($ownerRequest->title)
            ->assertSee($otherRequest->title)
            ->assertSee($reviewing->title)
            ->assertDontSee($approved->title)
            ->filterTable('user_id', $otherUser->id)
            ->assertSee($otherRequest->title)
            ->assertDontSee($ownerRequest->title)
            ->assertDontSee($reviewing->title)
            ->assertDontSee($approved->title)
            ->filterTable('created_at', ['created_from' => now()->subDay()->toDateString(), 'created_until' => now()->toDateString()])
            ->assertSee($otherRequest->title)
            ->assertDontSee($approved->title)
            ->searchTable('Seminar teknologi')
            ->assertSee($otherRequest->title)
            ->assertDontSee($ownerRequest->title)
            ->assertDontSee($reviewing->title)
            ->assertDontSee($approved->title);
    }

    private function request(?User $owner = null): ContentRequest
    {
        $owner ??= $this->owner;
        $request = ContentRequest::query()->create(['user_id' => $owner->id, 'title' => 'Konten uji '.uniqid(), 'status' => ContentStatus::Submitted, 'requested_start_at' => now()->addDay(), 'requested_end_at' => now()->addDays(2)]);
        MediaAsset::query()->create(['content_request_id' => $request->id, 'type' => 'image', 'original_name' => 'uji.jpg', 'path' => 'content/uji.jpg', 'mime' => 'image/jpeg', 'size_bytes' => 100, 'checksum_sha256' => str_repeat('a', 64)]);

        return $request;
    }
}
