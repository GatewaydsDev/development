<?php

namespace App\Support;

use App\Events\UserPermissionsChanged;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\DB;

class PermissionRealtime
{
    public static function publish(User $user): void
    {
        AccessPermissionCache::forgetUser($user);

        $userId = $user->id;
        $revision = $user->permissionsRevision();

        DB::afterCommit(function () use ($userId, $revision): void {
            rescue(fn () => broadcast(new UserPermissionsChanged($userId, $revision)));
        });
    }

    public static function publishLevel(UserLevel $level): void
    {
        User::query()
            ->where('level_id', $level->id)
            ->orderBy('id')
            ->each(fn (User $user) => self::publish($user));
    }
}
