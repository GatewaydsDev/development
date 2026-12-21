<?php

namespace App\Support;

use App\Models\UserLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UserLevelConsolidation
{
    public static function run(): void
    {
        if (! Schema::hasTable('user_levels')) {
            return;
        }

        self::ensureCanonicalSuperAdmin();
        self::classifyScopes();
        self::reassignSuperAdministrator();
        self::backfillMemberships();
    }

    public static function classifyName(?string $name, ?string $parentName = null): string
    {
        $name = trim((string) $name);
        $parentName = trim((string) $parentName);

        if (UserLevel::isSuperAdminName($name) || in_array($name, UserLevel::systemNames(), true)) {
            return UserLevel::SCOPE_SYSTEM;
        }

        if (self::isClientName($name) || self::isClientName($parentName) || str_starts_with($name, 'Sub-')) {
            return UserLevel::SCOPE_CLIENT;
        }

        return UserLevel::SCOPE_INTERNAL;
    }

    public static function isClientName(?string $name): bool
    {
        $name = trim((string) $name);

        if ($name === '') {
            return false;
        }

        if (in_array($name, UserLevel::clientNames(), true)) {
            return true;
        }

        return str_starts_with($name, 'Client ') || str_starts_with($name, 'Sub-');
    }

    private static function ensureCanonicalSuperAdmin(): void
    {
        $canonical = DB::table('user_levels')->where('name', UserLevel::SUPER_ADMIN)->first();

        if ($canonical) {
            return;
        }

        $duplicate = DB::table('user_levels')->where('name', 'Super Administrator')->first();

        if ($duplicate) {
            DB::table('user_levels')->where('id', $duplicate->id)->update([
                'name' => UserLevel::SUPER_ADMIN,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('user_levels')->insert([
            'uuid' => (string) Str::uuid(),
            'name' => UserLevel::SUPER_ADMIN,
            'scope' => UserLevel::SCOPE_SYSTEM,
            'deprecated' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function classifyScopes(): void
    {
        if (! Schema::hasColumn('user_levels', 'scope')) {
            return;
        }

        $parents = DB::table('user_levels')->pluck('name', 'id');

        foreach (DB::table('user_levels')->orderBy('id')->get(['id', 'name', 'parent_id']) as $level) {
            $parentName = $level->parent_id ? ($parents[$level->parent_id] ?? null) : null;
            $scope = self::classifyName($level->name, is_string($parentName) ? $parentName : null);

            DB::table('user_levels')->where('id', $level->id)->update([
                'scope' => $scope,
                'updated_at' => now(),
            ]);
        }
    }

    private static function reassignSuperAdministrator(): void
    {
        $canonicalId = DB::table('user_levels')->where('name', UserLevel::SUPER_ADMIN)->value('id');
        $duplicate = DB::table('user_levels')->where('name', 'Super Administrator')->first();

        if (! $canonicalId || ! $duplicate) {
            return;
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'level_id')) {
            DB::table('users')->where('level_id', $duplicate->id)->update(['level_id' => $canonicalId]);
        }

        if (Schema::hasTable('user_company_memberships')) {
            DB::table('user_company_memberships')
                ->where('user_level_id', $duplicate->id)
                ->update(['user_level_id' => $canonicalId, 'updated_at' => now()]);
        }

        $updates = [
            'scope' => UserLevel::SCOPE_SYSTEM,
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('user_levels', 'deprecated')) {
            $updates['deprecated'] = true;
        }

        DB::table('user_levels')->where('id', $duplicate->id)->update($updates);
        DB::table('user_levels')->where('id', $canonicalId)->update([
            'scope' => UserLevel::SCOPE_SYSTEM,
            'deprecated' => false,
            'updated_at' => now(),
        ]);
    }

    private static function backfillMemberships(): void
    {
        if (! Schema::hasTable('user_company_memberships') || ! Schema::hasTable('users')) {
            return;
        }

        $companyId = Schema::hasTable('companies')
            ? DB::table('companies')->where('is_active', true)->orderByDesc('id')->value('id')
            : null;
        $now = now();

        foreach (DB::table('users')->whereNotNull('level_id')->orderBy('id')->get(['id', 'level_id']) as $user) {
            $exists = DB::table('user_company_memberships')
                ->where('user_id', $user->id)
                ->where('user_level_id', $user->level_id)
                ->exists();

            if ($exists) {
                continue;
            }

            $clientCompanyId = Schema::hasTable('client_company_users')
                ? DB::table('client_company_users')->where('user_id', $user->id)->value('client_company_id')
                : null;

            DB::table('user_company_memberships')->insert([
                'user_id' => $user->id,
                'company_id' => $clientCompanyId ? null : $companyId,
                'client_company_id' => $clientCompanyId,
                'user_level_id' => $user->level_id,
                'is_default' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
