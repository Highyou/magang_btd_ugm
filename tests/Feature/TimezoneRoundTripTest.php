<?php

namespace Tests\Feature;

use App\Models\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TimezoneRoundTripTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_time_survives_database_round_trip_in_app_timezone(): void
    {
        $start = Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta');

        $schedule = Schedule::factory()->create(['start_at' => $start, 'end_at' => $start->copy()->addHour()]);

        $this->assertSame('2026-12-20 10:00', $schedule->fresh()->start_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
    }
}
