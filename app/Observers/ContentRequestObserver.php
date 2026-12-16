<?php

namespace App\Observers;

use App\Enums\ContentStatus;
use App\Events\ContentStatusChanged;
use App\Models\ContentRequest;
use Illuminate\Support\Facades\Event;

class ContentRequestObserver
{
    public function updated(ContentRequest $contentRequest): void
    {
        if (! $contentRequest->wasChanged('status') || ! in_array($contentRequest->status, [
            ContentStatus::Submitted,
            ContentStatus::UnderReview,
            ContentStatus::Approved,
            ContentStatus::Rejected,
            ContentStatus::RevisionRequested,
        ], true)) {
            return;
        }

        Event::dispatch(new ContentStatusChanged($contentRequest));
    }
}
