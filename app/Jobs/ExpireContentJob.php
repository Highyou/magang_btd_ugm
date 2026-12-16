<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use App\Services\SystemActor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ExpireContentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(ContentWorkflowService $workflow): void
    {
        ContentRequest::query()
            ->where('status', ContentStatus::Published)
            ->whereHas('schedules', fn ($query) => $query
                ->where('end_at', '<=', now())
                ->whereIn('sync_status', [SyncStatus::Pending, SyncStatus::Synced, SyncStatus::Failed]))
            ->with(['schedules' => fn ($query) => $query
                ->where('end_at', '<=', now())
                ->whereIn('sync_status', [SyncStatus::Pending, SyncStatus::Synced, SyncStatus::Failed])])
            ->each(function (ContentRequest $request) use ($workflow): void {
                DB::transaction(function () use ($request, $workflow): void {
                    $workflow->expire($request, SystemActor::instance());
                    $request->schedules->each(function ($schedule): void {
                        $schedule->sync_status = SyncStatus::Cancelled;
                        $schedule->save();
                    });
                });
            });
    }
}
