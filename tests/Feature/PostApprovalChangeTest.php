<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Filament\Resources\ContentRequestResource;
use App\Filament\Resources\ContentRequestResource\Pages\ViewContentRequest;
use App\Jobs\UnpublishScheduleJob;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\User;
use App\Services\ContentWorkflowService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PostApprovalChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private ContentWorkflowService $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('pengaju');
        $this->workflow = app(ContentWorkflowService::class);
        Storage::fake('media');
    }

    public function test_owner_can_request_time_change_for_each_post_approval_status(): void
    {
        foreach ([ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published] as $status) {
            $request = $this->request($status);
            $this->workflow->requestChangeAfterApproval($request, $this->owner, [
                'requested_start_at' => now()->addDays(3),
                'requested_end_at' => now()->addDays(4),
            ]);
            $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
            $this->assertNull($request->fresh()->reviewed_by);
            $this->assertDatabaseHas('activity_log', ['subject_id' => $request->id, 'properties->new_status' => 'under_review']);
        }
    }

    public function test_scheduled_and_published_change_cancel_active_schedules_and_unpublish_after_commit(): void
    {
        Bus::fake();
        foreach ([ContentStatus::Scheduled, ContentStatus::Published] as $status) {
            $request = $this->request($status);
            $schedule = Schedule::factory()->create(['content_request_id' => $request->id, 'sync_status' => SyncStatus::Pending]);
            $this->workflow->requestChangeAfterApproval($request, $this->owner, ['requested_end_at' => now()->addDays(5)]);
            $this->assertSame(SyncStatus::Cancelled, $schedule->fresh()->sync_status);
            if ($status === ContentStatus::Published) {
                Bus::assertDispatched(UnpublishScheduleJob::class, fn (UnpublishScheduleJob $job): bool => $job->scheduleId === $schedule->id);
            }
        }
    }

    public function test_media_change_replaces_active_asset_without_deleting_old_file(): void
    {
        $request = $this->request(ContentStatus::Approved);
        Storage::disk('media')->put('content/old.png', 'old-image-content');
        $old = MediaAsset::factory()->create(['content_request_id' => $request->id, 'path' => 'content/old.png']);
        $file = UploadedFile::fake()->image('new.png');
        $this->workflow->requestChangeAfterApproval($request, $this->owner, [], $file);
        $this->assertSoftDeleted('media_assets', ['id' => $old->id]);
        Storage::disk('media')->assertExists('content/old.png');
        $this->assertSame(1, $request->mediaAssets()->count());
        $this->assertSame(ContentStatus::UnderReview, $request->fresh()->status);
    }

    public function test_approver_can_claim_review_then_decide_after_change_request(): void
    {
        $approver = User::factory()->create();
        $approver->assignRole('approver');
        $request = $this->request(ContentStatus::Approved);
        $this->workflow->requestChangeAfterApproval($request, $this->owner, ['requested_end_at' => now()->addDays(6)]);
        $this->workflow->startReview($request->fresh(), $approver);
        $this->workflow->approve($request->fresh(), $approver);
        $this->assertSame(ContentStatus::Approved, $request->fresh()->status);

        $request2 = $this->request(ContentStatus::Scheduled);
        $this->workflow->requestChangeAfterApproval($request2, $this->owner, ['requested_end_at' => now()->addDays(7)]);
        $this->workflow->startReview($request2->fresh(), $approver);
        $this->workflow->reject($request2->fresh(), $approver, 'Tidak sesuai');
        $this->assertSame(ContentStatus::Rejected, $request2->fresh()->status);
    }

    public function test_rejects_unauthorized_actors_invalid_status_invalid_dates_and_empty_change(): void
    {
        $outsider = User::factory()->create();
        foreach ([ContentStatus::Draft, ContentStatus::Rejected, ContentStatus::Cancelled, ContentStatus::Expired] as $status) {
            try {
                $this->workflow->requestChangeAfterApproval($this->request($status), $this->owner, ['requested_end_at' => now()->addDays(4)]);
                $this->fail('Status harus ditolak.');
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        $approved = $this->request(ContentStatus::Approved);
        $this->expectException(AuthorizationException::class);
        $this->workflow->requestChangeAfterApproval($approved, $outsider, ['requested_end_at' => now()->addDays(4)]);
    }

    public function test_rejects_actor_without_pengaju_role_empty_change_and_invalid_br016(): void
    {
        $noRole = User::factory()->create();
        try {
            $this->workflow->requestChangeAfterApproval($this->request(ContentStatus::Approved), $noRole, ['requested_end_at' => now()->addDays(4)]);
            $this->fail('Role pengaju wajib.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $this->workflow->requestChangeAfterApproval($this->request(ContentStatus::Approved), $this->owner);
            $this->fail('Perubahan wajib diisi.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $request = $this->request(ContentStatus::Approved);
        $this->expectException(ValidationException::class);
        $this->workflow->requestChangeAfterApproval($request, $this->owner, [
            'requested_start_at' => now()->addDays(5),
            'requested_end_at' => now()->addDays(4),
        ]);
    }

    public function test_livewire_shows_change_action_only_for_eligible_owner(): void
    {
        foreach ([ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published] as $status) {
            $request = $this->request($status);
            Livewire::actingAs($this->owner)->test(ViewContentRequest::class, ['record' => $request->getRouteKey()])->assertSee('Ajukan perubahan');
        }

        $draft = $this->request(ContentStatus::Draft);
        Livewire::actingAs($this->owner)->test(ViewContentRequest::class, ['record' => $draft->getRouteKey()])->assertDontSee('Ajukan perubahan');

        $approver = User::factory()->create();
        $approver->assignRole('approver');
        $approved = $this->request(ContentStatus::Approved);
        Livewire::actingAs($approver)->test(ViewContentRequest::class, ['record' => $approved->getRouteKey()])->assertDontSee('Ajukan perubahan');

        $other = User::factory()->create();
        $other->assignRole('pengaju');
        $this->actingAs($other)->get(ContentRequestResource::getUrl('view', ['record' => $approved]))->assertNotFound();
    }

    private function request(ContentStatus $status): ContentRequest
    {
        return ContentRequest::factory()->create([
            'user_id' => $this->owner->id,
            'status' => $status,
            'requested_start_at' => now()->addDay(),
            'requested_end_at' => now()->addDays(2),
            'reviewed_by' => null,
        ]);
    }
}
