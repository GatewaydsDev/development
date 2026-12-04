<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserLevel;

class ServiceAccess
{
    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-services');
    }

    public static function canCreate(User $user): bool
    {
        return $user->permissionGranted('create-services', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
        ]));
    }

    public static function canUpdate(User $user): bool
    {
        return $user->permissionGranted('update-services', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]));
    }

    public static function canDelete(User $user): bool
    {
        return $user->permissionGranted('delete-services', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]));
    }
}
