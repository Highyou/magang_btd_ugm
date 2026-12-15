<?php

namespace Database\Seeders;

use App\Models\Screen;
use Illuminate\Database\Seeder;

class ScreenSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Layar Balairung', 'location' => 'Balairung, Bulaksumur', 'resolution_width' => 1920, 'resolution_height' => 1080, 'orientation' => 'landscape'],
            ['name' => 'Layar Perpustakaan', 'location' => 'Perpustakaan Pusat UGM', 'resolution_width' => 1920, 'resolution_height' => 1080, 'orientation' => 'landscape'],
            ['name' => 'Layar Grha Sabha Pramana', 'location' => 'Grha Sabha Pramana, Bulaksumur', 'resolution_width' => 1080, 'resolution_height' => 1920, 'orientation' => 'portrait'],
        ] as $screen) {
            Screen::firstOrCreate(['name' => $screen['name']], $screen + ['is_active' => true]);
        }
    }
}
