<?php

namespace Database\Factories;

use App\Enums\SyncStatus;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Schedule> */
class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    public function definition(): array
    {
        return [
            'content_request_id' => ContentRequest::factory(),
            'screen_id' => Screen::factory(),
            'start_at' => now()->addDay(),
            'end_at' => now()->addDays(2),
            'created_by' => User::factory(),
            'sync_status' => SyncStatus::Pending,
            'sync_attempts' => 0,
        ];
    }
}
