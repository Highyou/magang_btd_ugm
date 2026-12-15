<?php

namespace Tests\Feature;

use App\Filament\Resources\ActivityLogResource\Pages\ListActivities;
use App\Filament\Resources\ActivityLogResource\Pages\ViewActivity;
use App\Models\ContentRequest;
use App\Models\Screen;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_view_and_filter_activity_log_by_actor_time_and_subject(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $pengaju = User::role('pengaju')->firstOrFail();
        $operator = User::role('operator')->firstOrFail();

        $request = ContentRequest::create([
            'user_id' => $pengaju->id,
            'title' => 'Pengumuman Wisuda',
            'status' => 'draft',
            'requested_start_at' => now()->addDay(),
            'requested_end_at' => now()->addDays(2),
        ]);
        $screen = Screen::create(['name' => 'Layar Rektorat']);

        $log1 = activity('content-workflow')
            ->causedBy($pengaju)
            ->performedOn($request)
            ->log('Permintaan konten dikirim');
        $log1->forceFill(['created_at' => now()->subDays(5)])->saveQuietly();

        $log2 = activity('screen-management')
            ->causedBy($operator)
            ->performedOn($screen)
            ->log('Status layar diperiksa');
        $log2->forceFill(['created_at' => now()])->saveQuietly();

        $component = Livewire::actingAs($admin)->test(ListActivities::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$log1, $log2]);

        $component->filterTable('causer_id', (string) $pengaju->id)
            ->assertCanSeeTableRecords([$log1])
            ->assertCanNotSeeTableRecords([$log2])
            ->resetTableFilters();

        $component->filterTable('subject_type', Screen::class)
            ->assertCanSeeTableRecords([$log2])
            ->assertCanNotSeeTableRecords([$log1])
            ->resetTableFilters();

        $component->filterTable('created_at', [
            'from' => now()->subDay()->toDateString(),
            'until' => now()->toDateString(),
        ])
            ->assertCanSeeTableRecords([$log2])
            ->assertCanNotSeeTableRecords([$log1]);

        Livewire::actingAs($admin)->test(ViewActivity::class, ['record' => $log1->getRouteKey()])
            ->assertOk();
    }

    public function test_activity_log_is_read_only_and_forbidden_for_non_admin_roles(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $log = Activity::create([
            'log_name' => 'default',
            'description' => 'Catatan audit uji',
        ]);

        $this->assertFalse($admin->can('create', Activity::class));
        $this->assertFalse($admin->can('update', $log));
        $this->assertFalse($admin->can('delete', $log));

        foreach (['pengaju', 'approver', 'operator'] as $role) {
            $user = User::role($role)->firstOrFail();
            Livewire::actingAs($user)->test(ListActivities::class)->assertForbidden();
            Livewire::actingAs($user)->test(ViewActivity::class, ['record' => $log->getRouteKey()])->assertForbidden();
        }
    }
}
