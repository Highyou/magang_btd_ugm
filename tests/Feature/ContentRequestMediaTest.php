<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource\Pages\CreateContentRequest;
use App\Filament\Resources\ContentRequestResource\Pages\EditContentRequest;
use App\Filament\Resources\ContentRequestResource\Pages\ListContentRequests;
use App\Filament\Resources\ContentRequestResource\Pages\ViewContentRequest;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\ContentWorkflowService;
use App\Services\MediaAssetService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ContentRequestMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $otherPengaju;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('media');
        config(['content.media.max_image_mb' => 1, 'content.media.max_video_mb' => 1]);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('pengaju');
        $this->otherPengaju = User::factory()->create();
        $this->otherPengaju->assignRole('pengaju');
    }

    public function test_non_numeric_media_route_parameter_returns_not_found(): void
    {
        $this->actingAs($this->owner)->get('/media/not-a-number')->assertNotFound();
    }

    public function test_filament_create_form_saves_uploaded_image(): void
    {
        $temporaryFile = UploadedFile::fake()->image('poster.jpg');

        Livewire::actingAs($this->owner)
            ->test(CreateContentRequest::class)
            ->fillForm([
                'title' => 'Permintaan via Filament',
                'requested_start_at' => now()->addDay()->toDateTimeString(),
                'requested_end_at' => now()->addDays(2)->toDateTimeString(),
            ])
            ->upload('data.media_upload', [$temporaryFile])
            ->call('create')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('content_requests', ['title' => 'Permintaan via Filament']);
        $this->assertDatabaseCount('media_assets', 1);
        $this->assertSame([], Storage::disk('media')->allFiles('temporary'));
    }

    public function test_filament_media_failure_rolls_back_request_creation(): void
    {
        Storage::disk('media')->put('temporary/missing.jpg', 'plain text');

        Livewire::actingAs($this->owner)
            ->test(CreateContentRequest::class)
            ->fillForm([
                'title' => 'Harus rollback',
                'requested_start_at' => now()->addDay()->toDateTimeString(),
                'requested_end_at' => now()->addDays(2)->toDateTimeString(),
            ])
            ->set('data.media_upload', ['temporary/missing.jpg'])
            ->call('create')
            ->assertHasErrors(['media']);

        $this->assertDatabaseMissing('content_requests', ['title' => 'Harus rollback']);
        $this->assertSame([], Storage::disk('media')->allFiles('temporary'));
    }

    public function test_draft_without_media_cannot_be_submitted(): void
    {
        $request = $this->draft();

        try {
            app(ContentWorkflowService::class)->submit($request, $this->owner);
            $this->fail('Draft without media must not be submitted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('media', $exception->errors());
        }

        $this->assertSame(ContentStatus::Draft, $request->fresh()->status);
    }

    public function test_owner_can_create_draft_and_submit_with_active_media(): void
    {
        $request = $this->draft();
        app(MediaAssetService::class)->replace($request, UploadedFile::fake()->image('poster.jpg'), $this->owner);
        app(ContentWorkflowService::class)->submit($request, $this->owner);
        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
        $this->assertSame(1, $request->mediaAssets()->count());
    }

    public function test_validation_messages_are_indonesian_and_include_type_and_size_limits(): void
    {
        app()->setLocale('id');
        $this->assertSame('Tipe file tidak valid atau tidak sesuai dengan ekstensi. Unggah gambar atau video yang valid.', __('validation.media_invalid'));
        $this->assertSame('Ukuran file gambar melebihi batas 10 MB.', __('validation.media_too_large', ['type' => 'gambar', 'max' => 10]));
        $this->assertSame('media terlalu besar. Batas ukuran 12288 KB.', __('validation.max.file', ['attribute' => 'media', 'max' => 12288]));
    }

    public function test_fake_mp4_and_jpg_text_are_rejected_with_clear_validation_error(): void
    {
        $request = $this->draft();
        foreach ([
            UploadedFile::fake()->createWithContent('fake.mp4', 'not a video'),
            UploadedFile::fake()->createWithContent('fake.jpg', 'plain text'),
        ] as $file) {
            try {
                app(MediaAssetService::class)->replace($request, $file, $this->owner);
                $this->fail('Fake media must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('Tipe file tidak valid', $exception->errors()['media'][0]);
            }
        }
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_livewire_temporary_upload_limit_tracks_video_megabytes(): void
    {
        $maxMb = (int) config('content.media.max_video_mb');
        $maxKilobytes = (int) substr(config('livewire.temporary_file_upload.rules')[2], 4);

        $this->assertGreaterThanOrEqual($maxMb * 1024 * 1024, $maxKilobytes * 1000);
        $this->assertGreaterThanOrEqual(30, config('livewire.temporary_file_upload.max_upload_time'));
        $this->assertSame(209_716, (int) ceil(200 * 1024 * 1024 / 1000));
    }

    public function test_file_size_limit_uses_media_configuration(): void
    {
        $request = $this->draft();
        try {
            app(MediaAssetService::class)->replace($request, UploadedFile::fake()->image('large.jpg')->size(2048), $this->owner);
            $this->fail('Oversized image must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi batas 1 MB', $exception->errors()['media'][0]);
        }
    }

    public function test_replacing_media_soft_deletes_old_record_and_keeps_file_without_duplicate_active_media(): void
    {
        $request = $this->draft();
        $service = app(MediaAssetService::class);
        $old = $service->replace($request, UploadedFile::fake()->image('old.jpg'), $this->owner);
        $new = $service->replace($request, UploadedFile::fake()->image('new.jpg'), $this->owner);
        $this->assertSoftDeleted('media_assets', ['id' => $old->id]);
        $this->assertTrue(Storage::disk('media')->exists($old->path));
        $this->assertSame(1, $request->mediaAssets()->count());
        $this->assertNotSame($old->id, $new->id);
        $this->assertMatchesRegularExpression('/^content\/[0-9a-f-]+\.jpg$/', $new->path);
        $this->assertSame(hash('sha256', Storage::disk('media')->get($new->path)), $new->checksum_sha256);
    }

    public function test_media_preview_is_authorized_and_supports_range_requests(): void
    {
        $request = $this->draft();
        $path = 'content/video.mp4';
        Storage::disk('media')->put($path, str_repeat('a', 1024));
        $asset = MediaAsset::query()->create([
            'content_request_id' => $request->id, 'type' => 'video', 'original_name' => 'preview.mp4',
            'path' => $path, 'mime' => 'video/mp4', 'size_bytes' => 1024,
            'checksum_sha256' => hash('sha256', str_repeat('a', 1024)),
        ]);
        $this->get(route('media.show', $asset))->assertUnauthorized();
        $this->actingAs($this->otherPengaju)->get(route('media.show', $asset))->assertForbidden();
        $this->actingAs($this->owner)->get(route('media.show', $asset))->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $this->actingAs($this->owner)->get(route('media.show', $asset), ['Range' => 'bytes=0-99'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-99/1024');
        foreach (['approver', 'operator', 'admin'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->get(route('media.show', $asset))->assertOk();
        }
        $this->actingAs($this->owner)->get('/storage/'.$path)->assertForbidden();
    }

    public function test_owner_only_sees_and_edits_own_draft_or_revision_requests(): void
    {
        $own = $this->draft();
        $other = ContentRequest::query()->create([
            'user_id' => $this->otherPengaju->id, 'title' => 'Rahasia', 'status' => ContentStatus::Draft,
            'requested_start_at' => now()->addDay(), 'requested_end_at' => now()->addDays(2),
        ]);
        $this->actingAs($this->owner)->get('/content-requests')->assertOk()->assertSee('Permintaan milik sendiri')->assertDontSee('Rahasia');
        $this->actingAs($this->owner)->get('/content-requests/'.$other->id.'/edit')->assertNotFound();
        $updated = app(ContentWorkflowService::class)->updateDraft($own, ['title' => 'Judul baru'], $this->owner);
        $this->assertSame('Judul baru', $updated->title);
        $own->update(['status' => ContentStatus::Submitted]);
        $this->expectException(\InvalidArgumentException::class);
        app(ContentWorkflowService::class)->updateDraft($own, ['title' => 'Tidak boleh'], $this->owner);
    }

    public function test_owner_cancel_is_rejected_for_scheduled_and_published(): void
    {
        foreach ([ContentStatus::Scheduled, ContentStatus::Published] as $status) {
            $request = $this->draft();
            $request->update(['status' => $status]);
            try {
                app(ContentWorkflowService::class)->cancel($request, $this->owner);
                $this->fail("Cannot cancel {$status->value} request.");
            } catch (\InvalidArgumentException) {
                $this->assertSame($status, $request->fresh()->status);
            }
        }
    }

    public function test_owner_can_reach_edit_from_list_and_view_and_submit_from_edit(): void
    {
        $request = $this->draft();
        app(MediaAssetService::class)->replace($request, UploadedFile::fake()->image('poster.jpg'), $this->owner);

        Livewire::actingAs($this->owner)
            ->test(ListContentRequests::class)
            ->assertTableActionVisible('edit', $request)
            ->assertTableActionVisible('submit', $request);

        Livewire::actingAs($this->owner)
            ->test(ViewContentRequest::class, ['record' => $request->getKey()])
            ->assertActionVisible('edit')
            ->assertActionVisible('submit')
            ->assertActionVisible('cancelRequest')
            ->callAction('edit')
            ->assertSuccessful();

        Livewire::actingAs($this->owner)
            ->test(EditContentRequest::class, ['record' => $request->getKey()])
            ->assertActionVisible('submit')
            ->callAction('submit')
            ->assertHasNoErrors();

        $this->assertSame(ContentStatus::Submitted, $request->fresh()->status);
    }

    public function test_owner_table_filters_status_date_and_title_without_exposing_other_users_records(): void
    {
        $oldMatching = ContentRequest::factory()->create([
            'user_id' => $this->owner->id,
            'title' => 'Poster acara kampus',
            'status' => ContentStatus::Draft,
            'created_at' => now()->subDays(5),
        ]);
        $newMatching = ContentRequest::factory()->create([
            'user_id' => $this->owner->id,
            'title' => 'Poster acara kampus malam',
            'status' => ContentStatus::Draft,
            'created_at' => now()->subDay(),
        ]);
        $otherUserRequest = ContentRequest::factory()->create([
            'user_id' => $this->otherPengaju->id,
            'title' => 'Poster acara kampus rahasia',
            'status' => ContentStatus::Draft,
            'created_at' => now()->subDay(),
        ]);
        $submitted = ContentRequest::factory()->submitted()->create(['user_id' => $this->owner->id, 'title' => 'Poster acara kampus terkirim']);

        Livewire::actingAs($this->owner)->test(ListContentRequests::class)
            ->assertCanSeeTableRecords([$oldMatching->id, $newMatching->id, $submitted->id])
            ->assertCanNotSeeTableRecords([$otherUserRequest->id])
            ->filterTable('status', ContentStatus::Draft->value)
            ->assertCanSeeTableRecords([$oldMatching->id, $newMatching->id])
            ->assertCanNotSeeTableRecords([$submitted->id, $otherUserRequest->id])
            ->filterTable('created_at', ['created_from' => now()->subDays(2)->toDateString(), 'created_until' => now()->toDateString()])
            ->assertCanSeeTableRecords([$newMatching->id])
            ->assertCanNotSeeTableRecords([$oldMatching->id, $submitted->id, $otherUserRequest->id])
            ->searchTable('Poster acara kampus')
            ->assertCanSeeTableRecords([$newMatching->id])
            ->assertCanNotSeeTableRecords([$oldMatching->id, $submitted->id, $otherUserRequest->id]);
    }

    public function test_content_status_labels_are_defined_for_every_case(): void
    {
        foreach (ContentStatus::cases() as $status) {
            $this->assertNotEmpty($status->getLabel());
        }
    }

    private function draft(): ContentRequest
    {
        return app(ContentWorkflowService::class)->createDraft([
            'title' => 'Permintaan milik sendiri', 'requested_start_at' => now()->addDay(), 'requested_end_at' => now()->addDays(2),
        ], $this->owner);
    }

    public function test_filament_create_form_stores_original_name_and_shows_media(): void
    {
        $temporaryFile = UploadedFile::fake()->image('rencana tayang.jpg', 20, 20);

        Livewire::actingAs($this->owner)
            ->test(CreateContentRequest::class)
            ->fillForm([
                'title' => 'Permintaan dengan nama asli',
                'requested_start_at' => now()->addDay()->toDateTimeString(),
                'requested_end_at' => now()->addDays(2)->toDateTimeString(),
            ])
            ->upload('data.media_upload', [$temporaryFile])
            ->call('create')
            ->assertHasNoErrors();

        $request = ContentRequest::where('title', 'Permintaan dengan nama asli')->firstOrFail();
        $media = $request->mediaAssets()->whereNull('deleted_at')->firstOrFail();

        $this->assertSame($temporaryFile->getSize(), $media->size_bytes);
        $this->assertSame('rencana tayang.jpg', $media->original_name);

        Livewire::actingAs($this->owner)
            ->test(ViewContentRequest::class, ['record' => $request->getKey()])
            ->assertSee('rencana tayang.jpg')
            ->assertSee(route('media.show', $media), false);
    }

    public function test_edit_form_shows_current_media_and_keeps_it_without_new_upload(): void
    {
        $request = $this->draft();
        $existing = app(MediaAssetService::class)->replace(
            $request,
            UploadedFile::fake()->image('logo lama.jpg', 20, 20),
            $this->owner,
        );

        Livewire::actingAs($this->owner)
            ->test(EditContentRequest::class, ['record' => $request->getKey()])
            ->assertSee('logo lama.jpg')
            ->assertSee(route('media.show', $existing), false)
            ->fillForm([
                'title' => 'Permintaan ubah tanpa media baru',
                'requested_start_at' => now()->addDay()->toDateTimeString(),
                'requested_end_at' => now()->addDays(2)->toDateTimeString(),
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($existing->id, $request->fresh()->mediaAssets()->whereNull('deleted_at')->sole()->id);
        $this->assertDatabaseCount('media_assets', 1);
        $this->assertSame($existing->original_name, $request->fresh()->mediaAssets()->sole()->original_name);
    }

    public function test_edit_form_replaces_media_and_soft_deletes_old_record(): void
    {
        $request = $this->draft();
        $old = app(MediaAssetService::class)->replace(
            $request,
            UploadedFile::fake()->image('logo lama.jpg', 40, 40),
            $this->owner,
        );

        Livewire::actingAs($this->owner)
            ->test(EditContentRequest::class, ['record' => $request->getKey()])
            ->fillForm([
                'title' => 'Permintaan ubah media',
                'requested_start_at' => now()->addDay()->toDateTimeString(),
                'requested_end_at' => now()->addDays(2)->toDateTimeString(),
            ])
            ->upload('data.media_upload', [UploadedFile::fake()->image('logo baru.jpg')])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSoftDeleted('media_assets', ['id' => $old->id]);
        $this->assertTrue(Storage::disk('media')->exists($old->path));
        $this->assertSame(1, $request->fresh()->mediaAssets()->whereNull('deleted_at')->count());
        $new = $request->fresh()->mediaAssets()->whereNull('deleted_at')->sole();
        $this->assertSame('logo baru.jpg', $new->original_name);
    }

    public function test_edit_form_media_failure_rolls_back_request_and_leaves_no_orphan_file(): void
    {
        $request = $this->draft();
        $old = app(MediaAssetService::class)->replace(
            $request,
            UploadedFile::fake()->image('logo lama.jpg', 40, 40),
            $this->owner,
        );

        Livewire::actingAs($this->owner)
            ->test(EditContentRequest::class, ['record' => $request->getKey()])
            ->fillForm([
                'title' => 'Judul harus kembali',
                'requested_start_at' => now()->addDay()->toDateTimeString(),
                'requested_end_at' => now()->addDays(2)->toDateTimeString(),
            ])
            ->set('data.media_upload', ['temporary/gambar-hilang.jpg'])
            ->call('save')
            ->assertHasErrors(['media']);

        $this->assertSame('Permintaan milik sendiri', $request->fresh()->title);
        $this->assertSame($old->id, $request->fresh()->mediaAssets()->whereNull('deleted_at')->sole()->id);
        $this->assertSame($old->path, $request->fresh()->mediaAssets()->whereNull('deleted_at')->sole()->path);
        $this->assertTrue(Storage::disk('media')->exists($old->path));
    }
}
