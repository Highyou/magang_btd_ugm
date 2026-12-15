<?php

namespace App\Filament\Resources\ScreenResource\Pages;

use App\Filament\Resources\ScreenResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListScreens extends ListRecords
{
    protected static string $resource = ScreenResource::class;

    public function mount(): void
    {
        parent::mount();

        ScreenResource::resetConnectionCache();
        ScreenResource::resolveDisplayStatusMap();

        if ($error = ScreenResource::getLastConnectionError()) {
            Notification::make()
                ->title('Gagal memuat status koneksi layar')
                ->body($error)
                ->danger()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshStatus')
                ->label('Segarkan status')
                ->icon('heroicon-o-arrow-path')
                ->action(function (): void {
                    ScreenResource::resetConnectionCache();
                    ScreenResource::resolveDisplayStatusMap();

                    if ($error = ScreenResource::getLastConnectionError()) {
                        Notification::make()
                            ->title('Gagal memuat status koneksi layar')
                            ->body($error)
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Status koneksi layar diperbarui')
                        ->success()
                        ->send();
                }),
            CreateAction::make()->label('Tambah layar'),
        ];
    }
}
