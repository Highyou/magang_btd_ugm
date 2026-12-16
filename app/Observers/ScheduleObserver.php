<?php

namespace App\Observers;

use App\Enums\SyncStatus;
use App\Events\ScheduleSyncChanged;
use App\Models\Schedule;
use Illuminate\Support\Facades\Event;

class ScheduleObserver
{
    public function updated(Schedule $schedule): void
    {
        if (! $schedule->wasChanged('sync_status') || ! in_array($schedule->sync_status, [SyncStatus::Synced, SyncStatus::Failed], true)) {
            return;
        }

        Event::dispatch(new ScheduleSyncChanged($schedule));
    }
}
