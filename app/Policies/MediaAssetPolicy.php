<?php

namespace App\Policies;

use App\Models\MediaAsset;
use App\Models\User;

class MediaAssetPolicy
{
    public function view(User $user, MediaAsset $asset): bool
    {
        return $user->hasAnyRole(['approver', 'operator', 'admin'])
            || ($user->hasRole('pengaju') && $asset->contentRequest()->where('user_id', $user->id)->exists());
    }
}
