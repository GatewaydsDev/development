<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserLevel;

class BidAccess
{
    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-bids');
    }

    public static function canCreate(User $user): bool
    {
        return $user->permissionGranted('create-bids', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
        ]));
    }

    public static function canUpdate(User $user): bool
    {
        return $user->permissionGranted('update-bids', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]));
    }

    public static function canDelete(User $user): bool
    {
        return $user->permissionGranted('delete-bids', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]));
    }

    public static function canViewPage(User $user): bool
    {
        return $user->hasPermission('view-bid-page');
    }

    public static function canViewStages(User $user): bool
    {
        return $user->hasPermission('view-bid-stages');
    }

    public static function canViewRevisions(User $user): bool
    {
        return $user->hasPermission('view-bid-revisions');
    }
}
