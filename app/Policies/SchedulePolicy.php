<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;

class SchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['operator', 'admin']);
    }

    public function view(User $user, Schedule $schedule): bool
    {
        return $user->hasAnyRole(['operator', 'admin']);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('operator');
    }

    public function update(User $user, Schedule $schedule): bool
    {
        return false;
    }

    public function delete(User $user, Schedule $schedule): bool
    {
        return false;
    }
}
