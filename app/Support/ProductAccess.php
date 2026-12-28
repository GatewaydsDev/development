<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserLevel;

class ProductAccess
{
    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-products');
    }

    public static function canCreate(User $user): bool
    {
        return $user->permissionGranted('create-products', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
        ]));
    }

    public static function canUpdate(User $user): bool
    {
        return $user->permissionGranted('update-products', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]));
    }

    public static function canDelete(User $user): bool
    {
        return $user->permissionGranted('delete-products', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]));
    }
}
