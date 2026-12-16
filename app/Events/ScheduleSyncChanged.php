<?php

namespace App\Events;

use App\Enums\SyncStatus;
use App\Models\Schedule;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class ScheduleSyncChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(public Schedule $schedule) {}

    public function broadcastOn(): array
    {
        return in_array($this->schedule->sync_status, [SyncStatus::Synced, SyncStatus::Failed], true)
            ? [new PrivateChannel('role.operator')]
            : [];
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->schedule->id,
            'judul' => $this->schedule->contentRequest->title,
            'status' => $this->schedule->sync_status->value,
        ];
    }
}
