<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserLevel;

class TakeoffAccess
{
    public static function eligible(User $user): bool
    {
        if (ClientPortalAccess::companyMaster($user)) {
            return false;
        }

        if ($user->hasFullAccess()) {
            return true;
        }

        $user->loadMissing('level');

        return in_array($user->level?->name, [UserLevel::ADMINISTRATOR, UserLevel::ADMIN], true);
    }

    public static function canView(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('view-takeoffs', self::eligible($user));
    }

    public static function canCreate(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('create-takeoffs', self::eligible($user));
    }

    public static function canUpdate(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('update-takeoffs', self::eligible($user));
    }

    public static function canDelete(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('delete-takeoffs', self::eligible($user));
    }

    public static function canApprove(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('approve-takeoffs', self::eligible($user));
    }

    public static function canViewPricing(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('view-takeoff-pricing', self::eligible($user));
    }

    public static function canExport(User $user): bool
    {
        return self::allowed($user) && $user->permissionGranted('export-takeoffs', self::eligible($user));
    }

    public static function canConvert(User $user): bool
    {
        return self::allowed($user)
            && $user->permissionGranted('convert-takeoffs', self::eligible($user))
            && self::canViewPricing($user)
            && QuotationAccess::canUpdate($user);
    }

    public static function canViewListOpenings(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-list-openings');
    }

    public static function canViewListSelling(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-list-selling');
    }

    public static function canViewDrawings(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-drawings');
    }

    public static function canViewPricingMethod(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-pricing-method');
    }

    public static function canViewOpenings(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-openings');
    }

    public static function canViewOpeningQuotes(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-opening-quotes');
    }

    public static function canViewOpeningProducts(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-opening-products');
    }

    public static function canViewSummarization(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-summarization');
    }

    public static function canViewRevisions(User $user): bool
    {
        return self::allowed($user) && $user->hasPermission('view-takeoff-revisions');
    }

    /**
     * Company masters stay out of takeoffs even when a permission override would allow it.
     */
    private static function allowed(User $user): bool
    {
        return ! ClientPortalAccess::companyMaster($user);
    }
}
