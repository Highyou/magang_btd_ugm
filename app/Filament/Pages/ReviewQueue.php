<?php

namespace App\Filament\Pages;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ReviewQueue extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected string $view = 'filament.pages.review-queue';

    public ?string $note = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasRole('approver') || $user->hasRole('admin'));
    }

    public function getTitle(): string
    {
        return 'Antrean review';
    }

    public function table(Table $table): Table
    {
        return $table->query($this->getTableQuery()->with(['user', 'reviewer']))
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable(),
                TextColumn::make('user.name')->label('Pengaju'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('reviewer.name')->label('Reviewer'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([
                    ContentStatus::Submitted->value => ContentStatus::Submitted->getLabel(),
                    ContentStatus::UnderReview->value => ContentStatus::UnderReview->getLabel(),
                ]),
                Filter::make('created_at')
                    ->label('Tanggal dibuat')
                    ->schema([
                        DatePicker::make('created_from')->label('Dari'),
                        DatePicker::make('created_until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['created_from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['created_until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date))),
                SelectFilter::make('user_id')->label('Pengaju')->relationship('user', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('preview')->label('Pratinjau')->url(fn (ContentRequest $record): string => route('media.show', $record->mediaAssets()->firstOrFail()))->openUrlInNewTab(),
                Action::make('startReview')->label('Mulai review')->visible(fn (ContentRequest $record): bool => ($record->status === ContentStatus::Submitted || ($record->status === ContentStatus::UnderReview && $record->reviewed_by === null)) && $record->user_id !== Auth::id() && Auth::user()?->hasRole('approver'))
                    ->action(fn (ContentRequest $record) => $this->run(fn () => app(ContentWorkflowService::class)->startReview($record, Auth::user()))),
                Action::make('releaseReview')->label('Lepas review')->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::UnderReview && (Auth::user()?->hasRole('admin') || $record->reviewed_by === Auth::id()))
                    ->action(fn (ContentRequest $record) => $this->run(fn () => app(ContentWorkflowService::class)->releaseReview($record, Auth::user()))),
                Action::make('approve')->label('Setujui')->visible(fn (ContentRequest $record): bool => $this->canDecide($record))
                    ->requiresConfirmation()->action(fn (ContentRequest $record) => $this->run(fn () => app(ContentWorkflowService::class)->approve($record, Auth::user()))),
                Action::make('reject')->label('Tolak')->form([Textarea::make('note')->label('Alasan penolakan')->required()->validationMessages(['required' => 'Alasan penolakan wajib diisi.'])])
                    ->visible(fn (ContentRequest $record): bool => $this->canDecide($record))
                    ->action(fn (ContentRequest $record, array $data) => $this->run(fn () => app(ContentWorkflowService::class)->reject($record, Auth::user(), $data['note'] ?? null))),
                Action::make('requestRevision')->label('Minta revisi')->form([Textarea::make('note')->label('Catatan revisi')->required()->validationMessages(['required' => 'Catatan revisi wajib diisi.'])])
                    ->visible(fn (ContentRequest $record): bool => $this->canDecide($record))
                    ->action(fn (ContentRequest $record, array $data) => $this->run(fn () => app(ContentWorkflowService::class)->requestRevision($record, Auth::user(), $data['note'] ?? null))),
            ]);
    }

    public function startReview(int $id): void
    {
        $this->run(fn () => app(ContentWorkflowService::class)->startReview(ContentRequest::findOrFail($id), Auth::user()));
    }

    public function releaseReview(int $id): void
    {
        $this->run(fn () => app(ContentWorkflowService::class)->releaseReview(ContentRequest::findOrFail($id), Auth::user()));
    }

    public function approve(int $id): void
    {
        $this->run(fn () => app(ContentWorkflowService::class)->approve(ContentRequest::findOrFail($id), Auth::user()));
    }

    public function reject(int $id): void
    {
        $this->decide($id, 'reject');
    }

    public function requestRevision(int $id): void
    {
        $this->decide($id, 'revision');
    }

    public function getTableQuery(): Builder
    {
        return ContentRequest::query()->whereIn('status', [ContentStatus::Submitted, ContentStatus::UnderReview]);
    }

    private function canDecide(ContentRequest $record): bool
    {
        return $record->status === ContentStatus::UnderReview && $record->reviewed_by === Auth::id() && $record->user_id !== Auth::id() && Auth::user()?->hasRole('approver');
    }

    private function decide(int $id, string $decision): void
    {
        $this->validate(['note' => ['required', 'string']], ['note.required' => $decision === 'reject' ? 'Alasan penolakan wajib diisi.' : 'Catatan revisi wajib diisi.']);
        $record = ContentRequest::findOrFail($id);
        $succeeded = $this->run(fn () => $decision === 'reject'
            ? app(ContentWorkflowService::class)->reject($record, Auth::user(), $this->note)
            : app(ContentWorkflowService::class)->requestRevision($record, Auth::user(), $this->note));

        if ($succeeded) {
            $this->reset('note');
        }
    }

    private function run(callable $transition): bool
    {
        try {
            $transition();
            Notification::make()->title('Perubahan review berhasil disimpan.')->success()->send();
            $this->resetTable();

            return true;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (AuthorizationException|\InvalidArgumentException) {
            Notification::make()->title('Aksi tidak dapat dilakukan. Muat ulang antrean untuk melihat status terbaru.')->danger()->send();

            return false;
        } catch (\Throwable $exception) {
            report($exception);
            Notification::make()->title('Aksi tidak dapat dilakukan. Muat ulang antrean untuk melihat status terbaru.')->danger()->send();

            return false;
        }
    }
}
