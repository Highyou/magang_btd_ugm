<?php

namespace App\Services\Signage;

use App\Contracts\SignagePublisher;
use App\Models\MediaAsset;
use App\Models\Schedule;

class FakePublisher implements SignagePublisher
{
    public function uploadMedia(MediaAsset $media): string
    {
        return 'fake-media-'.$media->id;
    }

    public function createLayout(Schedule $schedule, string $xiboMediaId): string
    {
        return 'fake-layout-'.$schedule->id;
    }

    public function scheduleEvent(Schedule $schedule, string $xiboLayoutId): string
    {
        return 'fake-event-'.$schedule->id;
    }

    public function unpublishEvent(Schedule $schedule): void
    {
        // Simulation only; repeated calls have no side effects.
    }
}
