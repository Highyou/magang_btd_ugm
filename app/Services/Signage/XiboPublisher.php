<?php

namespace App\Services\Signage;

use App\Contracts\SignagePublisher;
use App\Models\MediaAsset;
use App\Models\Schedule;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class XiboPublisher implements SignagePublisher
{
    public function __construct(private readonly XiboClient $client) {}

    public function healthCheck(): bool
    {
        try {
            $response = $this->client->get('/api/about');

            return $response->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<int, array{display_id: string, display_group_id: ?string, name: string, online: ?bool, width: ?int, height: ?int}> */
    public function listDisplays(): array
    {
        $response = $this->client->get('/api/display');
        $this->ensureSuccess($response, 'mengambil daftar display Xibo');

        $items = $response->json();
        if (! is_array($items)) {
            return [];
        }

        $displays = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['displayId'])) {
                continue;
            }

            $displays[] = [
                'display_id' => (string) $item['displayId'],
                'display_group_id' => isset($item['displayGroupId']) ? (string) $item['displayGroupId'] : null,
                'name' => (string) ($item['display'] ?? 'Display #'.$item['displayId']),
                'online' => array_key_exists('loggedIn', $item) ? (bool) $item['loggedIn'] : null,
                'width' => isset($item['width']) ? (int) $item['width'] : null,
                'height' => isset($item['height']) ? (int) $item['height'] : null,
            ];
        }

        return $displays;
    }

    public function uploadMedia(MediaAsset $media): string
    {
        $disk = Storage::disk('media');
        if (! $disk->exists($media->path)) {
            throw new RuntimeException('Berkas media tidak ditemukan di penyimpanan privat: '.$media->path);
        }

        $stream = $disk->readStream($media->path);
        if (! is_resource($stream)) {
            throw new RuntimeException('Gagal membuka stream berkas media: '.$media->path);
        }

        try {
            $filename = $media->original_name ?: basename($media->path);
            $response = $this->client->uploadFile('/api/library', 'files[]', $stream, $filename, [
                'name' => $filename,
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $this->ensureSuccess($response, 'mengunggah media ke Xibo');

        $mediaId = $response->json('files.0.mediaId')
            ?? $response->json('0.mediaId')
            ?? $response->json('mediaId');

        if (blank($mediaId)) {
            throw new RuntimeException('Respons unggah media Xibo tidak berisi mediaId: '.$response->body());
        }

        return (string) $mediaId;
    }

    public function createLayout(Schedule $schedule, string $xiboMediaId): string
    {
        $schedule->loadMissing(['contentRequest.mediaAssets', 'screen']);

        $screen = $schedule->screen;
        $resolutionId = $this->findResolutionId($screen?->resolution_width, $screen?->resolution_height);

        $layoutName = sprintf(
            'CMS-%d-%s',
            $schedule->id,
            mb_substr((string) ($schedule->contentRequest?->title ?? 'Konten'), 0, 40)
        );

        $payload = [
            'name' => $layoutName,
            'description' => 'Dibuat otomatis oleh CMS UGM TV untuk jadwal #'.$schedule->id,
        ];
        if ($resolutionId !== null) {
            $payload['resolutionId'] = $resolutionId;
        }

        $createResponse = $this->client->postForm('/api/layout', $payload);
        $this->ensureSuccess($createResponse, 'membuat layout Xibo');

        $layoutId = $createResponse->json('layoutId');
        if (blank($layoutId)) {
            throw new RuntimeException('Respons pembuatan layout Xibo tidak berisi layoutId: '.$createResponse->body());
        }

        $playlistId = $createResponse->json('regions.0.regionPlaylist.playlistId');
        if (blank($playlistId)) {
            $detailResponse = $this->client->get('/api/layout', [
                'layoutId' => $layoutId,
                'embed' => 'regions,playlists',
            ]);
            $this->ensureSuccess($detailResponse, 'mengambil detail playlist layout Xibo');
            $playlistId = $detailResponse->json('0.regions.0.regionPlaylist.playlistId');
        }

        if (blank($playlistId)) {
            throw new RuntimeException('Playlist region untuk layout Xibo #'.$layoutId.' tidak ditemukan.');
        }

        $media = $schedule->contentRequest?->mediaAssets()->first();
        $assignPayload = [
            'media' => [(int) $xiboMediaId],
        ];
        if ($media !== null && $media->type?->value === 'image') {
            $assignPayload['duration'] = (int) config('signage.xibo.image_duration_seconds', 10);
            $assignPayload['useDuration'] = 1;
        }

        $assignResponse = $this->client->postForm('/api/playlist/library/assign/'.$playlistId, $assignPayload);
        $this->ensureSuccess($assignResponse, 'menambahkan media ke playlist layout Xibo');

        $publishResponse = $this->client->putForm('/api/layout/publish/'.$layoutId);
        $this->ensureSuccess($publishResponse, 'mempublikasikan layout Xibo #'.$layoutId);

        return (string) $layoutId;
    }

    public function scheduleEvent(Schedule $schedule, string $xiboLayoutId): string
    {
        $schedule->loadMissing('screen');

        $displayGroupId = $schedule->screen?->xibo_display_group_id;
        if (blank($displayGroupId)) {
            throw new RuntimeException('Layar belum memiliki xibo_display_group_id.');
        }

        $campaignId = $this->resolveCampaignId($xiboLayoutId);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        $response = $this->client->postForm('/api/schedule', [
            'eventTypeId' => 1,
            'campaignId' => $campaignId,
            'displayGroupIds' => [(int) $displayGroupId],
            'fromDt' => $schedule->start_at->copy()->timezone($timezone)->format('Y-m-d H:i:s'),
            'toDt' => $schedule->end_at->copy()->timezone($timezone)->format('Y-m-d H:i:s'),
            'isPriority' => 0,
            'displayOrder' => 0,
        ]);

        $this->ensureSuccess($response, 'membuat jadwal tayang di Xibo');

        $eventId = $response->json('eventId');
        if (blank($eventId)) {
            throw new RuntimeException('Respons jadwal Xibo tidak berisi eventId: '.$response->body());
        }

        return (string) $eventId;
    }

    public function unpublishEvent(Schedule $schedule): void
    {
        if (blank($schedule->xibo_event_id)) {
            return;
        }

        $response = $this->client->delete('/api/schedule/'.$schedule->xibo_event_id);

        if ($response->status() === 404) {
            return;
        }

        $this->ensureSuccess($response, 'menghapus event jadwal Xibo #'.$schedule->xibo_event_id);
    }

    protected function resolveCampaignId(string $xiboLayoutId): int
    {
        $response = $this->client->get('/api/layout', [
            'layoutId' => $xiboLayoutId,
        ]);
        $this->ensureSuccess($response, 'mengambil campaignId untuk layout Xibo #'.$xiboLayoutId);

        $campaignId = $response->json('0.campaignId') ?? $response->json('campaignId');
        if (blank($campaignId)) {
            throw new RuntimeException('campaignId tidak ditemukan untuk layout Xibo #'.$xiboLayoutId);
        }

        return (int) $campaignId;
    }

    protected function findResolutionId(?int $width, ?int $height): ?int
    {
        if ($width === null || $height === null) {
            return null;
        }

        $response = $this->client->get('/api/resolution');
        if ($response->failed()) {
            return null;
        }

        $resolutions = $response->json();
        if (! is_array($resolutions)) {
            return null;
        }

        foreach ($resolutions as $resolution) {
            if (
                is_array($resolution)
                && (int) ($resolution['width'] ?? 0) === $width
                && (int) ($resolution['height'] ?? 0) === $height
                && isset($resolution['resolutionId'])
            ) {
                return (int) $resolution['resolutionId'];
            }
        }

        return null;
    }

    protected function ensureSuccess(Response $response, string $context): void
    {
        if ($response->failed()) {
            throw new RuntimeException(
                sprintf('Gagal %s (HTTP %d): %s', $context, $response->status(), $response->body())
            );
        }
    }
}
