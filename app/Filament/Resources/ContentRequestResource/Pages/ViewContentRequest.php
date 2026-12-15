<?php

namespace App\Filament\Resources\ContentRequestResource\Pages;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewContentRequest extends ViewRecord
{
    protected static string $resource = ContentRequestResource::class;

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $owner = Auth::id() === $record->user_id && in_array('pengaju', Auth::user()->getRoleNames()->all(), true);
        $editable = $owner && in_array($record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true);
        $cancellable = $owner && in_array($record->status, [ContentStatus::Draft, ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::RevisionRequested, ContentStatus::Approved], true);

        return [
            EditAction::make()->label('Ubah')->visible(fn (): bool => $editable),
            Action::make('submit')->label($record->status === ContentStatus::RevisionRequested ? 'Kirim ulang' : 'Kirim')
                ->visible(fn (): bool => $editable)
                ->requiresConfirmation()
                ->action(fn () => app(ContentWorkflowService::class)->submit($record, Auth::user())),
            Action::make('cancelRequest')->label('Batalkan')
                ->visible(fn (): bool => $cancellable)
                ->requiresConfirmation()
                ->action(fn () => app(ContentWorkflowService::class)->cancel($record, Auth::user())),
        ];
    }
}
