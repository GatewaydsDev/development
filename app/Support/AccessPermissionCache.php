<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class AccessPermissionCache
{
    public static function key(User $user): string
    {
        $levelId = AccessContext::level($user)?->id ?? $user->level_id ?? 0;
        $companyId = AccessContext::companyId($user) ?? 0;

        return 'access-permissions:'.$user->id.':'.$companyId.':'.$levelId.':'.$user->permissionsRevision();
    }

    public static function remember(User $user, string $permission, callable $resolver): bool
    {
        $map = Cache::get(self::key($user));

        if (! is_array($map)) {
            $map = [];
        }

        if (array_key_exists($permission, $map)) {
            return (bool) $map[$permission];
        }

        $map[$permission] = (bool) $resolver();
        Cache::put(self::key($user), $map, now()->addMinutes(10));

        return $map[$permission];
    }

    public static function forgetUser(User $user): void
    {
        Cache::forget(self::key($user));

        $user->loadMissing('level');
        Cache::forget('access-permissions:'.$user->id.':0:'.($user->level_id ?? 0));
    }

    public static function forgetLevel(int $levelId): void
    {
        User::query()
            ->where('level_id', $levelId)
            ->orderBy('id')
            ->each(fn (User $user) => self::forgetUser($user));
    }
}
