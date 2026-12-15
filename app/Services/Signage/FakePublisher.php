<?php

namespace App\Services\Signage;

use App\Contracts\SignagePublisher;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;

class FakePublisher implements SignagePublisher
{
    public function healthCheck(): bool
    {
        return true;
    }

    /** @return array<int, array{display_id: string, display_group_id: ?string, name: string, online: ?bool, width: ?int, height: ?int}> */
    public function listDisplays(): array
    {
        return Screen::query()
            ->orderBy('id')
            ->get()
            ->map(fn (Screen $screen): array => [
                'display_id' => filled($screen->xibo_display_id) ? (string) $screen->xibo_display_id : 'fake-display-'.$screen->id,
                'display_group_id' => $screen->xibo_display_group_id,
                'name' => $screen->name,
                'online' => (bool) $screen->is_active,
                'width' => $screen->resolution_width,
                'height' => $screen->resolution_height,
            ])
            ->all();
    }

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
