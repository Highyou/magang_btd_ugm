<?php

namespace App\Events;

use App\Enums\ContentStatus;
use App\Models\ContentRequest as ContentRequestModel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class ContentStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(public ContentRequestModel $contentRequest) {}

    public function broadcastOn(): array
    {
        return match ($this->contentRequest->status) {
            ContentStatus::Submitted => [new PrivateChannel('role.approver')],
            ContentStatus::UnderReview, ContentStatus::Rejected, ContentStatus::RevisionRequested => [new PrivateChannel('users.'.$this->contentRequest->user_id)],
            ContentStatus::Approved => [new PrivateChannel('users.'.$this->contentRequest->user_id), new PrivateChannel('role.operator')],
            default => [],
        };
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->contentRequest->id,
            'judul' => $this->contentRequest->title,
            'status' => $this->contentRequest->status->value,
        ];
    }
}
