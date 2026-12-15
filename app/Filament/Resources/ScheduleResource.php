<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ScheduleResource\Pages\CreateSchedule;
use App\Filament\Resources\ScheduleResource\Pages\ListSchedules;
use App\Filament\Resources\ScheduleResource\Pages\ViewSchedule;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
                TextColumn::make('creator.name')->label('Dibuat oleh'),
                TextColumn::make('created_at')->label('Dibuat')->dateTime(),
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
