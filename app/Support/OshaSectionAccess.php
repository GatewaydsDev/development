<?php

namespace App\Support;

use App\Models\User;

class OshaSectionAccess
{
    public static function canView(?User $user): bool
    {
        return $user instanceof User && $user->hasPermission('view-osha-sections');
    }

    public static function canManage(?User $user): bool
    {
        return $user instanceof User && $user->hasPermission('manage-osha-sections');
    }
}
