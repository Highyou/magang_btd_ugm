<?php

namespace App\Services\Signage;

use App\Contracts\SignagePublisher;
use App\Models\Screen;

class SyncScreens
{
    public function __construct(private readonly SignagePublisher $publisher) {}

    /** @return array{created: int, updated: int, total: int} */
    public function handle(): array
    {
        $displays = $this->publisher->listDisplays();
        $created = 0;
        $updated = 0;

        foreach ($displays as $display) {
            $existing = Screen::query()
                ->where('xibo_display_id', $display['display_id'])
                ->first();

            $attributes = [
                'name' => $display['name'],
                'xibo_display_group_id' => $display['display_group_id'],
                'last_synced_at' => now(),
            ];

            if ($display['width'] !== null) {
                $attributes['resolution_width'] = $display['width'];
            }
            if ($display['height'] !== null) {
                $attributes['resolution_height'] = $display['height'];
            }

            if ($existing !== null) {
                $existing->update($attributes);
                $updated++;
            } else {
                Screen::query()->create(array_merge($attributes, [
                    'xibo_display_id' => $display['display_id'],
                    'is_active' => true,
                ]));
                $created++;
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'total' => count($displays),
        ];
    }
}
