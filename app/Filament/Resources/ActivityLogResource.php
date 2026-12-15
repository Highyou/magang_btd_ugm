<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages\ListActivities;
use App\Filament\Resources\ActivityLogResource\Pages\ViewActivity;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $modelLabel = 'log aktivitas';

    protected static ?string $pluralModelLabel = 'log aktivitas';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('created_at')
                ->label('Waktu')
                ->disabled(),
            TextInput::make('log_name')
                ->label('Kategori')
                ->disabled(),
            TextInput::make('description')
                ->label('Aktivitas')
                ->disabled(),
            TextInput::make('causer_label')
                ->label('Aktor')
                ->formatStateUsing(fn (?Activity $record): string => $record?->causer?->name ?? 'Sistem')
                ->disabled(),
            TextInput::make('subject_label')
                ->label('Objek')
                ->formatStateUsing(fn (?Activity $record): string => self::formatSubject($record))
                ->disabled(),
            KeyValue::make('properties')
                ->label('Detail perubahan')
                ->disabled(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['causer', 'subject']))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('causer.name')
                    ->label('Aktor')
                    ->default('Sistem')
                    ->searchable(),
                TextColumn::make('log_name')
                    ->label('Kategori')
                    ->badge(),
                TextColumn::make('description')
                    ->label('Aktivitas')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('subject')
                    ->label('Objek')
                    ->state(fn (Activity $record): string => self::formatSubject($record)),
            ])
            ->filters([
                SelectFilter::make('causer_id')
                    ->label('Aktor')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }

                        return $query
                            ->where('causer_type', User::class)
                            ->where('causer_id', $data['value']);
                    }),
                SelectFilter::make('subject_type')
                    ->label('Objek')
                    ->options([
                        ContentRequest::class => 'Permintaan Konten',
                        Schedule::class => 'Jadwal',
                        Screen::class => 'Layar',
                        User::class => 'Pengguna',
                    ]),
                Filter::make('created_at')
                    ->label('Rentang waktu')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat'),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'view' => ViewActivity::route('/{record}'),
        ];
    }

    public static function formatSubject(?Activity $record): string
    {
        if (! $record || ! $record->subject_type) {
            return '—';
        }

        $label = match ($record->subject_type) {
            ContentRequest::class => 'Permintaan Konten',
            Schedule::class => 'Jadwal',
            Screen::class => 'Layar',
            User::class => 'Pengguna',
            default => class_basename($record->subject_type),
        };

        return $label.' #'.$record->subject_id;
    }
}
