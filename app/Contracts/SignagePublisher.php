<?php

namespace App\Contracts;

use App\Models\MediaAsset;
use App\Models\Schedule;

interface SignagePublisher
{
    public function healthCheck(): bool;

    /** @return array<int, array{display_id: string, display_group_id: ?string, name: string, online: ?bool, width: ?int, height: ?int}> */
    public function listDisplays(): array;

    public function uploadMedia(MediaAsset $media): string;

    public function createLayout(Schedule $schedule, string $xiboMediaId): string;

    public function scheduleEvent(Schedule $schedule, string $xiboLayoutId): string;

    public function unpublishEvent(Schedule $schedule): void;
}
