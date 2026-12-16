<?php

namespace App\Filament\Resources\ContentRequestResource\Pages;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Http\UploadedFile;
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
        $changeable = $owner && in_array($record->status, [ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published], true);

        return [
            Action::make('requestChange')->label('Ajukan perubahan')
                ->visible(fn (): bool => $changeable)
                ->form([
                    FileUpload::make('media')->label('Media baru (opsional)')->disk('media')->acceptedFileTypes(['image/jpeg', 'image/png', 'video/mp4'])->storeFiles(false),
                    DateTimePicker::make('requested_start_at')->label('Mulai tayang'),
                    DateTimePicker::make('requested_end_at')->label('Selesai tayang'),
                    Textarea::make('note')->label('Catatan (opsional)'),
                ])
                ->action(function (array $data) use ($record): void {
                    $upload = $data['media'] ?? null;
                    if (is_array($upload)) {
                        $upload = reset($upload);
                    }
                    $media = $upload instanceof UploadedFile ? $upload : null;
                    app(ContentWorkflowService::class)->requestChangeAfterApproval(
                        $record,
                        Auth::user(),
                        array_filter(collect($data)->only(['requested_start_at', 'requested_end_at'])->all(), fn ($value): bool => filled($value)),
                        $media,
                        $data['note'] ?? null,
                    );
                }),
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
