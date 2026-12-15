<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var array<int, string> */
    protected array $oldRoles = [];

    protected bool $oldIsActive = true;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->record->roles->first()?->name;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->oldRoles = $this->record->roles->pluck('name')->values()->all();
        $this->oldIsActive = (bool) $this->record->is_active;

        return $data;
    }

    protected function afterSave(): void
    {
        $newRole = $this->data['role'] ?? null;

        if (filled($newRole)) {
            $this->record->syncRoles([$newRole]);
            $newRoles = [$newRole];

            if ($this->oldRoles !== $newRoles) {
                activity('user-management')
                    ->causedBy(Auth::user())
                    ->performedOn($this->record)
                    ->withProperties([
                        'old_roles' => $this->oldRoles,
                        'new_roles' => $newRoles,
                    ])
                    ->log('Peran pengguna diperbarui');
            }
        }

        if ($this->oldIsActive !== (bool) $this->record->is_active) {
            activity('user-management')
                ->causedBy(Auth::user())
                ->performedOn($this->record)
                ->withProperties([
                    'old_is_active' => $this->oldIsActive,
                    'new_is_active' => (bool) $this->record->is_active,
                ])
                ->log('Status aktif pengguna diperbarui');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetPassword')
                ->label('Reset kata sandi')
                ->icon('heroicon-o-key')
                ->color('warning')
                ->authorize('resetPassword')
                ->schema([
                    TextInput::make('password')
                        ->label('Kata sandi baru')
                        ->password()
                        ->revealable()
                        ->required()
                        ->minLength(8),
                    TextInput::make('password_confirmation')
                        ->label('Konfirmasi kata sandi baru')
                        ->password()
                        ->revealable()
                        ->required()
                        ->same('password'),
                ])
                ->action(function (array $data): void {
                    $this->record->update([
                        'password' => $data['password'],
                    ]);

                    activity('user-management')
                        ->causedBy(Auth::user())
                        ->performedOn($this->record)
                        ->log('Kata sandi pengguna direset oleh admin');

                    Notification::make()
                        ->title('Kata sandi berhasil direset')
                        ->success()
                        ->send();
                }),
            DeleteAction::make()->label('Hapus pengguna'),
        ];
    }
}
