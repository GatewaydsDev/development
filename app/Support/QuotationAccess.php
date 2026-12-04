<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserLevel;

class QuotationAccess
{
    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-quotations');
    }

    public static function canCreate(User $user): bool
    {
        return $user->permissionGranted('create-quotations', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
        ]));
    }

    public static function canUpdate(User $user): bool
    {
        return $user->permissionGranted('update-quotations', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]));
    }

    public static function canDelete(User $user): bool
    {
        return $user->permissionGranted('delete-quotations', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]));
    }
}
