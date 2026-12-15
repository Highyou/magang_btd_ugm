<?php

namespace App\Filament\Resources;

use App\Contracts\SignagePublisher;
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
use Throwable;

class ScreenResource extends Resource
{
    protected static ?string $model = Screen::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tv';

    protected static ?string $modelLabel = 'layar';

    protected static ?string $pluralModelLabel = 'layar';

    /** @var array<string, array{display_id: string, display_group_id: ?string, name: string, online: ?bool, width: ?int, height: ?int}>|null */
    protected static ?array $cachedDisplayMap = null;

    protected static ?string $lastConnectionError = null;

    public static function resetConnectionCache(): void
    {
        self::$cachedDisplayMap = null;
        self::$lastConnectionError = null;
    }

    public static function getLastConnectionError(): ?string
    {
        return self::$lastConnectionError;
    }

    /** @return array<string, array{display_id: string, display_group_id: ?string, name: string, online: ?bool, width: ?int, height: ?int}> */
    public static function resolveDisplayStatusMap(): array
    {
        if (self::$cachedDisplayMap !== null) {
            return self::$cachedDisplayMap;
        }

        try {
            $displays = app(SignagePublisher::class)->listDisplays();
            $map = [];

            foreach ($displays as $display) {
                if (filled($display['display_id'] ?? null)) {
                    $map['id:'.(string) $display['display_id']] = $display;
                }
                if (filled($display['name'] ?? null)) {
                    $map['name:'.mb_strtolower((string) $display['name'])] = $display;
                }
            }

            self::$lastConnectionError = null;
            self::$cachedDisplayMap = $map;
        } catch (Throwable $exception) {
            self::$lastConnectionError = 'Gagal mengambil status koneksi display: '.$exception->getMessage();
            self::$cachedDisplayMap = [];
        }

        return self::$cachedDisplayMap;
    }

    public static function resolveScreenConnectionState(Screen $record): string
    {
        $map = self::resolveDisplayStatusMap();

        if (self::$lastConnectionError !== null) {
            return 'Tidak diketahui';
        }

        $matched = null;
        if (filled($record->xibo_display_id) && isset($map['id:'.(string) $record->xibo_display_id])) {
            $matched = $map['id:'.(string) $record->xibo_display_id];
        } elseif (isset($map['id:fake-display-'.$record->id])) {
            $matched = $map['id:fake-display-'.$record->id];
        } elseif (isset($map['name:'.mb_strtolower($record->name)])) {
            $matched = $map['name:'.mb_strtolower($record->name)];
        }

        if ($matched === null) {
            return 'Tidak terdaftar';
        }

        return match ($matched['online'] ?? null) {
            true => 'Online',
            false => 'Offline',
            default => 'Tidak diketahui',
        };
    }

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
            TextColumn::make('connection_status')
                ->label('Status koneksi')
                ->badge()
                ->state(fn (Screen $record): string => self::resolveScreenConnectionState($record))
                ->color(fn (string $state): string => match ($state) {
                    'Online' => 'success',
                    'Offline' => 'danger',
                    default => 'gray',
                }),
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
