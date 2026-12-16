<?php

namespace App\Jobs;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use App\Services\SystemActor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class CloseStaleRevisionJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(ContentWorkflowService $workflow): void
    {
        ContentRequest::query()
            ->where('status', ContentStatus::RevisionRequested)
            ->where('revision_requested_at', '<=', now()->subDays((int) config('content.revision_autoclose_days', 7)))
            ->eachById(function (ContentRequest $request) use ($workflow): void {
                try {
                    $workflow->closeStaleRevision($request, SystemActor::instance());
                } catch (Throwable $exception) {
                    Log::error('Failed to close stale revision.', [
                        'content_request_id' => $request->id,
                        'exception' => $exception,
                    ]);
                }
            });
    }
}
