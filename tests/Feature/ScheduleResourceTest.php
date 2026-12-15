<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Filament\Resources\ScheduleResource\Pages\CreateSchedule;
use App\Models\ContentRequest;
use App\Models\Screen;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScheduleResourceTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->operator = User::role('operator')->firstOrFail();
        $this->owner = User::role('pengaju')->firstOrFail();
    }

    public function test_operator_can_schedule_approved_and_expired_content(): void
    {
        $screen = Screen::query()->create(['name' => 'Layar Utama', 'is_active' => true]);
        foreach ([ContentStatus::Approved, ContentStatus::Expired] as $index => $status) {
            $request = $this->content($status, 'Konten '.$index);
            Livewire::actingAs($this->operator)->test(CreateSchedule::class)
                ->fillForm([
                    'content_request_id' => $request->id,
                    'screen_id' => $screen->id,
                    'start_at' => now()->addDays($index + 1)->format('Y-m-d H:i:s'),
                    'end_at' => now()->addDays($index + 2)->format('Y-m-d H:i:s'),
                ])
                ->call('create')->assertHasNoFormErrors();

            $this->assertSame(ContentStatus::Scheduled, $request->fresh()->status);
            $this->assertDatabaseHas('schedules', [
                'content_request_id' => $request->id,
                'screen_id' => $screen->id,
                'sync_status' => 'pending',
            ]);
        }
    }

    public function test_br016_rejects_end_at_not_after_start_at(): void
    {
        $request = $this->content(ContentStatus::Approved, 'Konten waktu invalid');
        $screen = Screen::query()->create(['name' => 'Layar Aktif', 'is_active' => true]);
        Livewire::actingAs($this->operator)->test(CreateSchedule::class)
            ->fillForm([
                'content_request_id' => $request->id,
                'screen_id' => $screen->id,
                'start_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'end_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->call('create')->assertHasFormErrors(['end_at']);
    }

    public function test_form_only_offers_approved_or_expired_requests_and_active_screens(): void
    {
        $approved = $this->content(ContentStatus::Approved, 'Tersedia');
        $draft = $this->content(ContentStatus::Draft, 'Draft tersembunyi');
        $active = Screen::query()->create(['name' => 'Aktif', 'is_active' => true]);
        Screen::query()->create(['name' => 'Nonaktif', 'is_active' => false]);
        $component = Livewire::actingAs($this->operator)->test(CreateSchedule::class);
        $this->assertArrayHasKey($approved->id, $component->instance()->form->getComponent('content_request_id')->getOptions());
        $this->assertArrayNotHasKey($draft->id, $component->instance()->form->getComponent('content_request_id')->getOptions());
        $this->assertArrayHasKey($active->id, $component->instance()->form->getComponent('screen_id')->getOptions());
    }

    public function test_admin_can_view_but_cannot_create_schedules(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $this->actingAs($admin)->get('/schedules')->assertOk();
        Livewire::actingAs($admin)->test(CreateSchedule::class)->assertForbidden();
    }

    public function test_pengaju_and_approver_are_forbidden_from_schedule_resource(): void
    {
        foreach (['pengaju', 'approver'] as $role) {
            $user = User::role($role)->firstOrFail();
            Livewire::actingAs($user)->test(CreateSchedule::class)->assertForbidden();
        }
    }

    public function test_workflow_rejects_status_other_than_approved_or_expired(): void
    {
        $request = $this->content(ContentStatus::Draft, 'Draft');
        $screen = Screen::query()->create(['name' => 'Layar Aktif', 'is_active' => true]);
        Livewire::actingAs($this->operator)->test(CreateSchedule::class)
            ->fillForm([
                'content_request_id' => $request->id,
                'screen_id' => $screen->id,
                'start_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'end_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            ])
            ->call('create')->assertHasFormErrors(['content_request_id' => 'in']);
        $this->assertSame(ContentStatus::Draft, $request->fresh()->status);
        $this->assertDatabaseMissing('schedules', ['content_request_id' => $request->id]);
    }

    private function content(ContentStatus $status, string $title): ContentRequest
    {
        return ContentRequest::query()->create([
            'user_id' => $this->owner->id,
            'title' => $title,
            'status' => $status,
            'requested_start_at' => now()->addDays(3),
            'requested_end_at' => now()->addDays(4),
        ]);
    }
}
