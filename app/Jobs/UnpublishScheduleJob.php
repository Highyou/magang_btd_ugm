<?php

namespace App\Jobs;

use App\Contracts\SignagePublisher;
use App\Enums\SyncStatus;
use App\Models\Schedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class UnpublishScheduleJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(public int $scheduleId) {}

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(SignagePublisher $publisher): void
    {
        $schedule = Schedule::query()->findOrFail($this->scheduleId);
        if ($schedule->sync_status === SyncStatus::Cancelled) {
            return;
        }

        if (filled($schedule->xibo_event_id)) {
            $publisher->unpublishEvent($schedule);
        }

        $schedule->sync_status = SyncStatus::Cancelled;
        $schedule->last_error = null;
        $schedule->save();
    }

    public function failed(Throwable $exception): void
    {
        $schedule = Schedule::query()->find($this->scheduleId);
        if ($schedule === null) {
            return;
        }

        $schedule->last_error = $exception->getMessage();
        $schedule->save();
    }
}
