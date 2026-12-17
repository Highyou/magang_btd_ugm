<?php

namespace App\Console\Commands;

use App\Enums\SyncStatus;
use App\Models\Schedule;
use App\Models\Screen;
use App\Services\Signage\XiboClient;
use Illuminate\Console\Command;

class XiboReconcileCommand extends Command
{
    protected $signature = 'xibo:reconcile';

    protected $description = 'Melaporkan perbedaan status jadwal lokal dengan event di Xibo (hanya baca, tanpa mutasi).';

    public function handle(XiboClient $client): int
    {
        $displayGroupIds = Screen::query()
            ->whereNotNull('xibo_display_group_id')
            ->pluck('xibo_display_group_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $remoteEventIds = [];
        foreach ($displayGroupIds as $groupId) {
            $response = $client->get('/api/schedule/data/events', [
                'displayGroupIds' => [(int) $groupId],
            ]);

            if ($response->failed()) {
                $this->error("Gagal mengambil event Xibo untuk displayGroupId={$groupId} (HTTP {$response->status()}).");

                return self::FAILURE;
            }

            $events = $response->json('events') ?? $response->json();
            if (! is_array($events)) {
                continue;
            }

            foreach ($events as $event) {
                if (is_array($event) && isset($event['eventId'])) {
                    $remoteEventIds[(string) $event['eventId']] = true;
                }
            }
        }

        $localSynced = Schedule::query()
            ->where('sync_status', SyncStatus::Synced)
            ->whereNotNull('xibo_event_id')
            ->get(['id', 'xibo_event_id', 'xibo_layout_id']);

        $localEventIds = [];
        $missingInXibo = [];

        foreach ($localSynced as $schedule) {
            $eventId = (string) $schedule->xibo_event_id;
            $localEventIds[$eventId] = true;

            if (! isset($remoteEventIds[$eventId])) {
                $missingInXibo[] = [
                    'schedule_id' => $schedule->id,
                    'xibo_event_id' => $eventId,
                    'xibo_layout_id' => $schedule->xibo_layout_id,
                ];
            }
        }

        $orphansInXibo = array_values(array_diff(array_keys($remoteEventIds), array_keys($localEventIds)));

        $this->info('Ringkasan Rekonsiliasi Xibo (read-only):');
        $this->line('- Jadwal lokal tersinkron : '.count($localEventIds));
        $this->line('- Event terdeteksi di Xibo: '.count($remoteEventIds));
        $this->line('- Hilang di Xibo          : '.count($missingInXibo));
        $this->line('- Objek yatim di Xibo     : '.count($orphansInXibo));

        if ($missingInXibo !== []) {
            $this->table(['Schedule ID', 'Xibo Event ID', 'Xibo Layout ID'], $missingInXibo);
        }

        if ($orphansInXibo !== []) {
            $this->warn('Event yatim di Xibo (tidak tercatat di CMS): '.implode(', ', $orphansInXibo));
        }

        return self::SUCCESS;
    }
}
