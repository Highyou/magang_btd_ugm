<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', fn (User $user, int $id): bool => (int) $user->id === (int) $id
    && $user->hasRole('pengaju'));

Broadcast::channel('role.approver', fn (User $user): bool => $user->hasRole('approver'));

Broadcast::channel('role.operator', fn (User $user): bool => $user->hasRole('operator'));
