<?php

namespace Tests\Feature;

use App\Contracts\SignagePublisher;
use App\Filament\Resources\ScreenResource;
use App\Filament\Resources\ScreenResource\Pages\ListScreens;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ScreenStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ScreenResource::resetConnectionCache();
    }

    public function test_screen_status_page_displays_online_and_offline_status_from_publisher(): void
    {
        $operator = User::role('operator')->firstOrFail();
        $onlineScreen = Screen::create(['name' => 'Layar Online', 'is_active' => true]);
        $offlineScreen = Screen::create(['name' => 'Layar Offline', 'is_active' => false]);

        Livewire::actingAs($operator)->test(ListScreens::class)
            ->assertOk()
            ->assertTableColumnStateSet('connection_status', 'Online', $onlineScreen)
            ->assertTableColumnStateSet('connection_status', 'Offline', $offlineScreen);
    }

    public function test_screen_status_failure_shows_error_notification_without_crashing(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $screen = Screen::create(['name' => 'Layar Gangguan', 'is_active' => true]);

        $this->app->bind(SignagePublisher::class, fn (): SignagePublisher => new class implements SignagePublisher
        {
            public function healthCheck(): bool
            {
                return false;
            }

            public function listDisplays(): array
            {
                throw new RuntimeException('Koneksi ke server Xibo terputus');
            }

            public function uploadMedia(MediaAsset $media): string
            {
                return '';
            }

            public function createLayout(Schedule $schedule, string $xiboMediaId): string
            {
                return '';
            }

            public function scheduleEvent(Schedule $schedule, string $xiboLayoutId): string
            {
                return '';
            }

            public function unpublishEvent(Schedule $schedule): void {}
        });

        Livewire::actingAs($admin)->test(ListScreens::class)
            ->assertOk()
            ->assertNotified('Gagal memuat status koneksi layar')
            ->assertTableColumnStateSet('connection_status', 'Tidak diketahui', $screen);
    }
}
