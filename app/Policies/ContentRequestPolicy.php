<?php

namespace App\Policies;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Models\User;

class ContentRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('pengaju');
    }

    public function view(User $user, ContentRequest $request): bool
    {
        return $user->hasRole('pengaju') && $request->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('pengaju');
    }

    public function update(User $user, ContentRequest $request): bool
    {
        return $user->hasRole('pengaju') && $request->user_id === $user->id
            && in_array($request->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true);
    }

    public function delete(User $user, ContentRequest $request): bool
    {
        return $this->update($user, $request);
    }
}
