<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ScreenResource\Pages\CreateScreen;
use App\Filament\Resources\ScreenResource\Pages\EditScreen;
use App\Filament\Resources\ScreenResource\Pages\ListScreens;
use App\Filament\Resources\ScreenResource\Pages\ViewScreen;
use App\Models\Screen;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ScreenResource extends Resource
{
    protected static ?string $model = Screen::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tv';

    protected static ?string $modelLabel = 'layar';

    protected static ?string $pluralModelLabel = 'layar';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('location')->label('Lokasi'),
            TextInput::make('resolution_width')->label('Lebar resolusi')->numeric()->integer()->minValue(1),
            TextInput::make('resolution_height')->label('Tinggi resolusi')->numeric()->integer()->minValue(1),
            Select::make('orientation')->label('Orientasi')->options(['landscape' => 'Landscape', 'portrait' => 'Portrait'])->required()->default('landscape'),
            Toggle::make('is_active')->label('Aktif')->default(true),
            TextInput::make('xibo_display_id')->label('ID display Xibo'),
            TextInput::make('xibo_display_group_id')->label('ID grup display Xibo'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable(),
            TextColumn::make('resolution')->label('Resolusi')->state(fn (Screen $record): string => ($record->resolution_width ?? '—').'×'.($record->resolution_height ?? '—')),
            TextColumn::make('orientation')->label('Orientasi'),
            TextColumn::make('location')->label('Lokasi'),
            TextColumn::make('is_active')->label('Status')->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif'),
            TextColumn::make('last_synced_at')->label('Sinkron terakhir')->dateTime(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScreens::route('/'),
            'create' => CreateScreen::route('/create'),
            'view' => ViewScreen::route('/{record}'),
            'edit' => EditScreen::route('/{record}/edit'),
        ];
    }
}
