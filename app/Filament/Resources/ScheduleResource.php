<?php

namespace App\Filament\Resources;

use App\Enums\ContentStatus;
use App\Enums\SyncStatus;
use App\Filament\Resources\ScheduleResource\Pages\CreateSchedule;
use App\Filament\Resources\ScheduleResource\Pages\ListSchedules;
use App\Filament\Resources\ScheduleResource\Pages\ViewSchedule;
use App\Jobs\PublishScheduleJob;
use App\Jobs\UnpublishScheduleJob;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Services\ContentWorkflowService;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ScheduleResource extends Resource
{
    protected static ?string $model = Schedule::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $modelLabel = 'jadwal';

    protected static ?string $pluralModelLabel = 'jadwal';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('content_request_id')
                ->label('Konten')
                ->options(fn (): array => ContentRequest::query()
                    ->whereIn('status', ['approved', 'expired'])
                    ->orderBy('title')
                    ->get()
                    ->mapWithKeys(fn (ContentRequest $request): array => [$request->id => $request->title.' ('.$request->status->value.')'])
                    ->all())
                ->required(),
            Select::make('screen_id')
                ->label('Layar')
                ->options(fn (): array => Screen::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->required(),
            DateTimePicker::make('start_at')->label('Mulai')->required(),
            DateTimePicker::make('end_at')->label('Selesai')->required()->after('start_at'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('contentRequest.title')->label('Konten'),
                TextColumn::make('screen.name')->label('Layar'),
                TextColumn::make('start_at')->label('Mulai')->dateTime(),
                TextColumn::make('end_at')->label('Selesai')->dateTime(),
                TextColumn::make('sync_status')->label('Status sinkronisasi')->badge(),
                TextColumn::make('last_error')->label('Galat terakhir')->limit(40)->toggleable(),
                TextColumn::make('creator.name')->label('Dibuat oleh'),
                TextColumn::make('created_at')->label('Dibuat')->dateTime(),
            ])
            ->recordActions([
                Action::make('publish')
                    ->label('Terbitkan')
                    ->icon('heroicon-o-paper-airplane')
                    ->requiresConfirmation()
                    ->visible(fn (Schedule $record): bool => (Auth::user()?->hasRole('operator') ?? false)
                        && $record->sync_status === SyncStatus::Pending
                        && $record->contentRequest?->status === ContentStatus::Scheduled)
                    ->action(function (Schedule $record): void {
                        PublishScheduleJob::dispatch($record->id);
                        Notification::make()->title('Publikasi dijadwalkan')->success()->send();
                    }),
                Action::make('retry')
                    ->label('Coba ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->visible(fn (Schedule $record): bool => (Auth::user()?->hasRole('operator') ?? false)
                        && $record->sync_status === SyncStatus::Failed
                        && $record->contentRequest?->status === ContentStatus::Scheduled)
                    ->action(function (Schedule $record): void {
                        PublishScheduleJob::dispatch($record->id);
                        Notification::make()->title('Publikasi ulang dijadwalkan')->success()->send();
                    }),
                Action::make('cancelSchedule')
                    ->label('Batalkan jadwal')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->schema([
                        Textarea::make('note')->label('Catatan pembatalan'),
                    ])
                    ->visible(fn (Schedule $record): bool => (Auth::user()?->hasRole('operator') ?? false)
                        && in_array($record->contentRequest?->status, [ContentStatus::Scheduled, ContentStatus::Published], true)
                        && $record->sync_status !== SyncStatus::Cancelled)
                    ->action(function (Schedule $record, array $data): void {
                        try {
                            app(ContentWorkflowService::class)->cancelSchedule(
                                $record->contentRequest,
                                Auth::user(),
                                $data['note'] ?? null,
                            );
                            UnpublishScheduleJob::dispatch($record->id);
                            Notification::make()->title('Jadwal dibatalkan')->success()->send();
                        } catch (InvalidArgumentException|DomainException|AuthorizationException|ValidationException $exception) {
                            Notification::make()->title('Pembatalan gagal')->body($exception->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchedules::route('/'),
            'create' => CreateSchedule::route('/create'),
            'view' => ViewSchedule::route('/{record}'),
        ];
    }
}
