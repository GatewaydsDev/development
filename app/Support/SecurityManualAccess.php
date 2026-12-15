<?php

namespace App\Support;

use App\Models\SecurityManual;
use App\Models\User;

class SecurityManualAccess
{
    public const SCOPES = [
        'all',
        'estimating',
        'project_management',
        'shop_warehouse',
        'field_crew',
    ];

    public const CATEGORIES = [
        'phishing_scam',
        'payment_change_request',
        'lost_device',
        'workflow_friction',
        'other',
    ];

    public const URGENCIES = ['low', 'medium', 'high', 'critical'];

    public const STATUSES = ['open', 'in_review', 'resolved', 'policy_updated'];

    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-security-manual');
    }

    public static function canManage(User $user): bool
    {
        return $user->hasPermission('manage-security-manual');
    }

    /**
     * @return list<string>
     */
    public static function scopesFor(User $user): array
    {
        if (self::canManage($user)) {
            return self::SCOPES;
        }

        $name = strtolower((string) $user->level?->name);
        $scopes = ['all'];

        if (str_contains($name, 'sales') || str_contains($name, 'estimat')) {
            $scopes[] = 'estimating';
        }

        if (str_contains($name, 'project')) {
            $scopes[] = 'project_management';
        }

        if (str_contains($name, 'foreman') || str_contains($name, 'field')) {
            $scopes[] = 'field_crew';
        }

        if ($name === 'employee') {
            $scopes[] = 'shop_warehouse';
            $scopes[] = 'field_crew';
        }

        return array_values(array_unique($scopes));
    }

    public static function canRead(User $user, SecurityManual $manual): bool
    {
        if (! self::canView($user) && ! self::canManage($user)) {
            return false;
        }

        if (self::canManage($user)) {
            return true;
        }

        return $manual->is_published && in_array($manual->role_scope, self::scopesFor($user), true);
    }
}
