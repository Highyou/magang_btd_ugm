<?php

namespace Tests\Feature;

use App\Filament\Resources\ScreenResource\Pages\CreateScreen;
use App\Filament\Resources\ScreenResource\Pages\EditScreen;
use App\Filament\Resources\ScreenResource\Pages\ListScreens;
use App\Filament\Resources\ScreenResource\Pages\ViewScreen;
use App\Models\Screen;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ScreenSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScreenResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_list_create_update_and_delete_screens(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $this->actingAs($admin)->get('/screens')->assertOk();

        Livewire::actingAs($admin)->test(CreateScreen::class)
            ->fillForm([
                'name' => 'Perpustakaan',
                'location' => 'Bulaksumur',
                'resolution_width' => 1920,
                'resolution_height' => 1080,
                'orientation' => 'landscape',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $screen = Screen::where('name', 'Perpustakaan')->firstOrFail();

        Livewire::actingAs($admin)->test(EditScreen::class, ['record' => $screen->getRouteKey()])
            ->fillForm([
                'name' => 'Perpustakaan Barat',
                'location' => 'Bulaksumur',
                'resolution_width' => 1920,
                'resolution_height' => 1080,
                'orientation' => 'landscape',
                'is_active' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Perpustakaan Barat', $screen->fresh()->name);

        Livewire::actingAs($admin)->test(EditScreen::class, ['record' => $screen->getRouteKey()])
            ->callAction('delete')
            ->assertHasNoErrors();
        $this->assertDatabaseMissing('screens', ['id' => $screen->id]);
    }

    public function test_operator_can_view_screen_list_and_detail_but_not_mutate(): void
    {
        $operator = User::role('operator')->firstOrFail();
        $screen = Screen::create(['name' => 'Layar Utama']);

        Livewire::actingAs($operator)->test(ListScreens::class)->assertOk()->assertActionHidden('create');
        Livewire::actingAs($operator)->test(ViewScreen::class, ['record' => $screen->getRouteKey()])->assertOk();
        Livewire::actingAs($operator)->test(CreateScreen::class)->assertForbidden();
        Livewire::actingAs($operator)->test(EditScreen::class, ['record' => $screen->getRouteKey()])->assertForbidden();
    }

    public function test_pengaju_and_approver_are_forbidden_from_screen_resource(): void
    {
        foreach (['pengaju', 'approver'] as $role) {
            $user = User::role($role)->firstOrFail();
            Livewire::actingAs($user)->test(ListScreens::class)->assertForbidden();
            Livewire::actingAs($user)->test(CreateScreen::class)->assertForbidden();
        }
    }

    public function test_screen_seeder_is_idempotent_and_creates_sample_screens_outside_production(): void
    {
        $this->seed(ScreenSeeder::class);
        $this->seed(ScreenSeeder::class);
        $this->assertGreaterThanOrEqual(3, Screen::count());
        $this->assertDatabaseHas('screens', ['orientation' => 'landscape', 'resolution_width' => 1920, 'resolution_height' => 1080]);
        $this->assertDatabaseHas('screens', ['orientation' => 'portrait', 'resolution_width' => 1080, 'resolution_height' => 1920]);

        $this->app->detectEnvironment(fn () => 'production');
        $before = Screen::count();
        app(DatabaseSeeder::class)->run();
        $this->assertSame($before, Screen::count());
    }
}
