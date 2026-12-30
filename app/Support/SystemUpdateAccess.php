<?php

namespace App\Support;

use App\Models\SystemUpdate;
use App\Models\User;

class SystemUpdateAccess
{
    public static function canManage(User $user): bool
    {
        return $user->hasPermission('view-system-updates');
    }

    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-system-updates')
            || ($user->level_id !== null && SystemUpdate::query()->recent()->visibleTo($user)->exists());
    }

    public static function canSeeDeployNotes(User $user): bool
    {
        return $user->isSuperAdmin() && $user->actingAsSuperAdmin();
    }
}
