<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserLevel;

class ContractorAccess
{
    public static function canView(User $user): bool
    {
        return $user->permissionGranted('view-contractors', self::canAccessContractors($user));
    }

    public static function canCreate(User $user): bool
    {
        return $user->permissionGranted('create-contractors', self::canAccessContractors($user));
    }

    public static function canUpdate(User $user): bool
    {
        return $user->permissionGranted('update-contractors', self::canAccessContractors($user));
    }

    public static function canDelete(User $user): bool
    {
        return $user->permissionGranted('delete-contractors', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]));
    }

    private static function canAccessContractors(User $user): bool
    {
        return $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]);
    }
}
