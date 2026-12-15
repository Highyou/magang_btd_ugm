<?php

namespace App\Filament\Resources\ContentRequestResource\Pages;

use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EditContentRequest extends EditRecord
{
    protected static string $resource = ContentRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('Kembali')->color('gray')->url(fn (): string => ContentRequestResource::getUrl('view', ['record' => $this->getRecord()])),
            Action::make('submit')->label(fn (): string => $this->getRecord()->status->value === 'revision_requested' ? 'Kirim ulang' : 'Kirim')
                ->visible(fn (): bool => in_array($this->getRecord()->status->value, ['draft', 'revision_requested'], true))
                ->requiresConfirmation()
                ->action(fn () => app(ContentWorkflowService::class)->submit($this->getRecord(), Auth::user())),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $updated = app(ContentWorkflowService::class)->updateDraft($record, $data, Auth::user());
            ContentRequestResource::persistMedia($updated, $this->data['media_upload'] ?? null);

            return $updated;
        });
    }
}
