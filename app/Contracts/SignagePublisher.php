<?php

namespace App\Contracts;

use App\Models\MediaAsset;
use App\Models\Schedule;

interface SignagePublisher
{
    public function uploadMedia(MediaAsset $media): string;

    public function createLayout(Schedule $schedule, string $xiboMediaId): string;

    public function scheduleEvent(Schedule $schedule, string $xiboLayoutId): string;

    public function unpublishEvent(Schedule $schedule): void;
}
