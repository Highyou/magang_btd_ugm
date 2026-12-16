<?php

namespace App\Listeners;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Events\ContentStatusChanged;
use App\Events\ScheduleSyncChanged;
use App\Filament\Pages\ReviewQueue;
use App\Filament\Resources\ContentRequestResource;
use App\Filament\Resources\ScheduleResource;
use App\Models\ContentRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendStatusNotifications implements ShouldQueue
{
    public function handleContentStatusChanged(ContentStatusChanged $event): void
    {
        $request = $event->contentRequest;

        $recipients = match ($request->status) {
            ContentStatus::Submitted => User::role('approver')->whereKeyNot($request->user_id)->get(),
            ContentStatus::UnderReview, ContentStatus::Approved, ContentStatus::Rejected, ContentStatus::RevisionRequested => User::query()->whereKey($request->user_id)->get(),
            default => collect(),
        };

        if ($request->status === ContentStatus::Approved) {
            $recipients = $recipients->merge(User::role('operator')->get());
        }

        $url = match ($request->status) {
            ContentStatus::Submitted => ReviewQueue::getUrl(),
            default => ContentRequestResource::getUrl('view', ['record' => $request]),
        };

        $this->sendToEach($recipients, $request->title, $request->status->getLabel(), $url);
    }

    public function handleScheduleSyncChanged(ScheduleSyncChanged $event): void
    {
        $schedule = $event->schedule;

        if (! in_array($schedule->sync_status, [SyncStatus::Synced, SyncStatus::Failed], true)) {
            return;
        }

        $this->sendToEach(
            User::role('operator')->get(),
            $schedule->contentRequest->title,
            $schedule->sync_status->value,
            ScheduleResource::getUrl('index'),
        );
    }

    private function sendToEach(iterable $users, string $title, string $status, string $url): void
    {
        foreach ($users as $user) {
            try {
                Notification::make()
                    ->title($title)
                    ->body($status)
                    ->actions([Action::make('view')->label('Lihat')->url($url)])
                    ->sendToDatabase($user);
            } catch (Throwable $exception) {
                Log::error('Gagal mengirim notifikasi status.', [
                    'user_id' => $user->getKey(),
                    'exception' => $exception,
                ]);
            }
        }
    }
}
