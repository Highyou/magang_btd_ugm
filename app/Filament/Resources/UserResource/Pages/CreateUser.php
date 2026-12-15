<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        $role = $this->data['role'] ?? null;

        if (filled($role)) {
            $this->record->syncRoles([$role]);
        }

        activity('user-management')
            ->causedBy(Auth::user())
            ->performedOn($this->record)
            ->withProperties([
                'new_roles' => filled($role) ? [$role] : [],
                'is_active' => (bool) $this->record->is_active,
            ])
            ->log('Pengguna baru dibuat');
    }
}
