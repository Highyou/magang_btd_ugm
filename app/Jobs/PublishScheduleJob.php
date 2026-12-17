<?php

namespace App\Jobs;

use App\Contracts\SignagePublisher;
use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Models\Schedule;
use App\Services\ContentWorkflowService;
use App\Services\SystemActor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class PublishScheduleJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 600; // upload video <=200 MB ke Xibo bisa makan menit; harus < REDIS_QUEUE_RETRY_AFTER

    public function __construct(public int $scheduleId) {}

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(SignagePublisher $publisher, ContentWorkflowService $workflow): void
    {
        $schedule = Schedule::query()->with(['contentRequest.mediaAssets'])->findOrFail($this->scheduleId);
        if ($schedule->sync_status === SyncStatus::Cancelled || $schedule->contentRequest->status !== ContentStatus::Scheduled) {
            return;
        }

        $schedule->sync_attempts++;
        $schedule->last_error = null;
        $schedule->save();

        try {
            $media = $schedule->contentRequest->mediaAssets()->firstOrFail();
            if (blank($media->xibo_media_id)) {
                $media->xibo_media_id = $publisher->uploadMedia($media);
                $media->save();
            }
            if (blank($schedule->xibo_layout_id)) {
                $schedule->xibo_layout_id = $publisher->createLayout($schedule, $media->xibo_media_id);
                $schedule->save();
            }
            if (blank($schedule->xibo_event_id)) {
                $schedule->xibo_event_id = $publisher->scheduleEvent($schedule, $schedule->xibo_layout_id);
                $schedule->save();
            }

            $schedule->sync_status = SyncStatus::Synced;
            $schedule->published_at = now();
            $schedule->last_error = null;
            $schedule->save();

            if ($schedule->contentRequest->status->value === 'scheduled') {
                $workflow->publish($schedule->contentRequest, SystemActor::instance());
            }
        } catch (Throwable $exception) {
            $schedule->sync_status = SyncStatus::Failed;
            $schedule->last_error = $exception->getMessage();
            $schedule->save();
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $schedule = Schedule::query()->find($this->scheduleId);
        if ($schedule === null) {
            return;
        }

        $schedule->sync_status = SyncStatus::Failed;
        $schedule->last_error = $exception->getMessage();
        $schedule->save();
    }
}
