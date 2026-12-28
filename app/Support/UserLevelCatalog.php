<?php

namespace App\Support;

use App\Models\UserLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UserLevelCatalog
{
    /**
     * @return list<array{name: string, scope: string, sort_order: int, permissions_from: string|null, parent?: string|null}>
     */
    public static function definitions(): array
    {
        return [
            ['name' => UserLevel::SUPER_ADMIN, 'scope' => UserLevel::SCOPE_SYSTEM, 'sort_order' => 1, 'permissions_from' => UserLevel::SUPER_ADMIN],
            ['name' => UserLevel::ADMINISTRATOR, 'scope' => UserLevel::SCOPE_SYSTEM, 'sort_order' => 10, 'permissions_from' => UserLevel::ADMINISTRATOR],
            ['name' => UserLevel::SALES_MANAGER, 'scope' => UserLevel::SCOPE_SYSTEM, 'sort_order' => 20, 'permissions_from' => UserLevel::SUPER_SALES_MANAGER],
            ['name' => UserLevel::SALES_ACCOUNT_MANAGER, 'scope' => UserLevel::SCOPE_SYSTEM, 'sort_order' => 30, 'permissions_from' => UserLevel::SUPER_SALES_MANAGER],
            ['name' => UserLevel::PROJECT_MANAGER, 'scope' => UserLevel::SCOPE_INTERNAL, 'sort_order' => 40, 'permissions_from' => UserLevel::PROJECT_MANAGER],
            ['name' => UserLevel::FOREMAN, 'scope' => UserLevel::SCOPE_INTERNAL, 'sort_order' => 50, 'permissions_from' => UserLevel::FOREMAN],
            ['name' => UserLevel::JOURNEY_EMPLOYEE, 'scope' => UserLevel::SCOPE_INTERNAL, 'sort_order' => 60, 'permissions_from' => UserLevel::EMPLOYEE],
            ['name' => UserLevel::CLIENT, 'scope' => UserLevel::SCOPE_CLIENT, 'sort_order' => 100, 'permissions_from' => UserLevel::CLIENT_VIEW, 'parent' => null],
            ['name' => UserLevel::CLIENT_ADMIN, 'scope' => UserLevel::SCOPE_CLIENT, 'sort_order' => 110, 'permissions_from' => UserLevel::CLIENT_ADMINISTRATOR, 'parent' => UserLevel::CLIENT],
            ['name' => UserLevel::CLIENT_COORDINATOR, 'scope' => UserLevel::SCOPE_CLIENT, 'sort_order' => 120, 'permissions_from' => UserLevel::CLIENT_MANAGER, 'parent' => UserLevel::CLIENT],
            ['name' => UserLevel::CLIENT_VIEWER, 'scope' => UserLevel::SCOPE_CLIENT, 'sort_order' => 130, 'permissions_from' => UserLevel::CLIENT_VIEW, 'parent' => UserLevel::CLIENT],
        ];
    }

    public static function descriptionFor(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return 'Custom level. Permissions are set in Access Control.';
        }

        $descriptions = [
            UserLevel::SUPER_ADMIN => 'Super administrator of the system. Full access to every company, user, and setting.',
            'Super Administrator' => 'Super administrator of the system. Full access to every company, user, and setting.',
            UserLevel::ADMINISTRATOR => 'Administers users, companies, and day-to-day system settings.',
            UserLevel::ADMIN => 'Administers users, companies, and day-to-day system settings.',
            UserLevel::OFFICE_ADMINISTRATOR => 'Administers users, companies, and day-to-day system settings.',
            UserLevel::OPERATIONS_BRANCH_MANAGER => 'Administers users, companies, and day-to-day system settings.',
            UserLevel::SALES_MANAGER => 'Leads sales work, bids, and account follow-up for the company.',
            UserLevel::SUPER_SALES_MANAGER => 'Leads sales work, bids, and account follow-up for the company.',
            UserLevel::SALES_ACCOUNT_MANAGER => 'Handles assigned accounts, bids, and customer follow-up.',
            UserLevel::PROJECT_MANAGER => 'Manages assigned projects, takeoffs, and job coordination.',
            UserLevel::ESTIMATOR => 'Manages assigned projects, takeoffs, and job coordination.',
            UserLevel::FOREMAN => 'Leads field crews, schedules, and job progress on assigned work.',
            UserLevel::JOURNEY_EMPLOYEE => 'Works assigned jobs, schedules, and daily tasks.',
            UserLevel::EMPLOYEE => 'Works assigned jobs, schedules, and daily tasks.',
            UserLevel::FIELD_TECHNICIAN => 'Works assigned jobs, schedules, and daily tasks.',
            UserLevel::USER => 'Standard staff login for assigned workspace tasks.',
            UserLevel::VISITOR => 'Limited visitor access to the workspace.',
            UserLevel::CLIENT => 'Groups the client portal levels for a customer company.',
            UserLevel::CLIENT_ADMIN => 'Administers that client company’s portal users and approvals.',
            UserLevel::CLIENT_ADMINISTRATOR => 'Administers that client company’s portal users and approvals.',
            UserLevel::CLIENT_APPROVER_LEGACY => 'Administers that client company’s portal users and approvals.',
            UserLevel::CLIENT_COORDINATOR => 'Coordinates that client company’s projects and portal activity.',
            UserLevel::CLIENT_MANAGER => 'Coordinates that client company’s projects and portal activity.',
            UserLevel::CLIENT_PROJECT_MANAGER => 'Coordinates that client company’s projects and portal activity.',
            UserLevel::CLIENT_COORDINATOR_LEGACY => 'Coordinates that client company’s projects and portal activity.',
            UserLevel::CLIENT_VIEWER => 'Views that client company’s assigned projects, pictures, and job progression.',
            UserLevel::CLIENT_VIEW => 'Views that client company’s assigned projects, pictures, and job progression.',
        ];

        return $descriptions[$name] ?? 'Custom level. Permissions are set in Access Control.';
    }

    /**
     * @return array<string, string>
     */
    public static function aliases(): array
    {
        return [
            'Super Administrator' => UserLevel::SUPER_ADMIN,
            UserLevel::OFFICE_ADMINISTRATOR => UserLevel::ADMINISTRATOR,
            UserLevel::OPERATIONS_BRANCH_MANAGER => UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN => UserLevel::ADMINISTRATOR,
            UserLevel::SUPER_SALES_MANAGER => UserLevel::SALES_MANAGER,
            UserLevel::EMPLOYEE => UserLevel::JOURNEY_EMPLOYEE,
            UserLevel::FIELD_TECHNICIAN => UserLevel::JOURNEY_EMPLOYEE,
            UserLevel::ESTIMATOR => UserLevel::PROJECT_MANAGER,
            UserLevel::CLIENT => UserLevel::CLIENT_VIEWER,
            UserLevel::CLIENT_VIEW => UserLevel::CLIENT_VIEWER,
            UserLevel::CLIENT_MANAGER => UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_PROJECT_MANAGER => UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_COORDINATOR_LEGACY => UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_ADMINISTRATOR => UserLevel::CLIENT_ADMIN,
            UserLevel::CLIENT_APPROVER_LEGACY => UserLevel::CLIENT_ADMIN,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function clientAliases(): array
    {
        return [
            UserLevel::CLIENT_VIEW => UserLevel::CLIENT_VIEWER,
            UserLevel::CLIENT_MANAGER => UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_PROJECT_MANAGER => UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_COORDINATOR_LEGACY => UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_ADMINISTRATOR => UserLevel::CLIENT_ADMIN,
            UserLevel::CLIENT_APPROVER_LEGACY => UserLevel::CLIENT_ADMIN,
        ];
    }

    public static function seed(): void
    {
        if (! Schema::hasTable('user_levels')) {
            return;
        }

        self::reassignLegacyLevels();

        foreach (self::definitions() as $definition) {
            $existing = DB::table('user_levels')->where('name', $definition['name'])->first();
            $source = $definition['permissions_from']
                ? UserLevel::query()->where('name', $definition['permissions_from'])->first()
                : null;
            $permissions = $source?->defaultPermissions()
                ?? (new UserLevel(['name' => $definition['name']]))->defaultPermissions();

            $payload = [
                'scope' => $definition['scope'],
                'sort_order' => $definition['sort_order'],
                'updated_at' => now(),
            ];

            if (array_key_exists('parent', $definition) && $definition['parent'] === null) {
                $payload['parent_id'] = null;
            }

            if (Schema::hasColumn('user_levels', 'is_active')) {
                $payload['is_active'] = true;
            }

            if (Schema::hasColumn('user_levels', 'deprecated')) {
                $payload['deprecated'] = false;
            }

            if (Schema::hasColumn('user_levels', 'is_deprecated')) {
                $payload['is_deprecated'] = false;
            }

            if ($existing) {
                DB::table('user_levels')->where('id', $existing->id)->update($payload);

                continue;
            }

            DB::table('user_levels')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $definition['name'],
                'permissions' => json_encode($permissions),
                'mobile_permissions' => json_encode($permissions),
                'created_at' => now(),
                ...$payload,
            ]);
        }

        self::nestClientLevels();
        self::deactivateLegacyRows();
        self::syncClientPermissions();
        self::syncCatalogPermissions();
        self::grantAdministratorUserAccess();
    }

    private static function grantAdministratorUserAccess(): void
    {
        $level = UserLevel::query()->where('name', UserLevel::ADMINISTRATOR)->first();

        if (! $level) {
            return;
        }

        $permissions = is_array($level->permissions) ? $level->permissions : $level->defaultPermissions();
        $mobile = is_array($level->mobile_permissions) ? $level->mobile_permissions : $permissions;

        foreach (['view-users', 'create-users', 'update-users'] as $permission) {
            $permissions[$permission] = true;
            $mobile[$permission] = true;
        }

        $level->forceFill([
            'permissions' => $permissions,
            'mobile_permissions' => $mobile,
        ])->save();
    }

    public static function reassignLegacyLevels(): void
    {
        if (! Schema::hasTable('user_levels')) {
            return;
        }

        foreach (self::aliases() as $legacy => $canonical) {
            $from = DB::table('user_levels')->where('name', $legacy)->first();
            $to = DB::table('user_levels')->where('name', $canonical)->first();

            if (! $from) {
                continue;
            }

            if (! $to) {
                DB::table('user_levels')->where('id', $from->id)->update([
                    'name' => $canonical,
                    'updated_at' => now(),
                ]);

                continue;
            }

            if ((int) $from->id === (int) $to->id) {
                continue;
            }

            self::reassignLevelUsers((int) $from->id, (int) $to->id);
        }
    }

    public static function syncClientPermissions(): void
    {
        if (! Schema::hasTable('user_levels')) {
            return;
        }

        $names = [
            UserLevel::CLIENT,
            UserLevel::CLIENT_VIEW,
            UserLevel::CLIENT_VIEWER,
            UserLevel::CLIENT_MANAGER,
            UserLevel::CLIENT_COORDINATOR,
            UserLevel::CLIENT_COORDINATOR_LEGACY,
            UserLevel::CLIENT_ADMINISTRATOR,
            UserLevel::CLIENT_APPROVER,
            UserLevel::CLIENT_ADMIN,
            UserLevel::CLIENT_APPROVER_LEGACY,
        ];

        foreach ($names as $name) {
            $level = UserLevel::query()->where('name', $name)->first();

            if (! $level) {
                continue;
            }

            $permissions = $level->defaultPermissions();
            $level->forceFill([
                'permissions' => $permissions,
                'mobile_permissions' => $permissions,
                'scope' => UserLevel::SCOPE_CLIENT,
            ])->save();
        }

        UserLevel::query()
            ->where('scope', UserLevel::SCOPE_CLIENT)
            ->whereNotIn('name', $names)
            ->each(function (UserLevel $level): void {
                $permissions = is_array($level->permissions) ? $level->permissions : $level->defaultPermissions();
                $mobile = is_array($level->mobile_permissions) ? $level->mobile_permissions : $permissions;

                foreach (UserLevel::CLIENT_DENIED as $permission) {
                    $permissions[$permission] = false;
                    $mobile[$permission] = false;
                }

                $level->forceFill([
                    'permissions' => $permissions,
                    'mobile_permissions' => $mobile,
                ])->save();
            });
    }

    public static function nestClientLevels(): void
    {
        if (! Schema::hasTable('user_levels') || ! Schema::hasColumn('user_levels', 'parent_id')) {
            return;
        }

        $parentId = DB::table('user_levels')->where('name', UserLevel::CLIENT)->value('id');

        if (! $parentId) {
            return;
        }

        DB::table('user_levels')
            ->whereIn('name', [
                UserLevel::CLIENT_ADMIN,
                UserLevel::CLIENT_COORDINATOR,
                UserLevel::CLIENT_VIEWER,
            ])
            ->update([
                'parent_id' => $parentId,
                'scope' => UserLevel::SCOPE_CLIENT,
                'updated_at' => now(),
            ]);
    }

    public static function reassignClientAliases(): void
    {
        self::reassignLegacyLevels();
    }

    public static function deactivateLegacyRows(): void
    {
        $kept = array_column(self::definitions(), 'name');
        $legacy = array_values(array_diff([
            'Super Administrator',
            ...array_keys(self::aliases()),
        ], $kept));

        $updates = ['updated_at' => now()];

        if (Schema::hasColumn('user_levels', 'deprecated')) {
            $updates['deprecated'] = true;
        }

        if (Schema::hasColumn('user_levels', 'is_deprecated')) {
            $updates['is_deprecated'] = true;
        }

        if (Schema::hasColumn('user_levels', 'is_active')) {
            $updates['is_active'] = false;
        }

        DB::table('user_levels')->whereIn('name', $legacy)->update($updates);
    }

    private static function syncCatalogPermissions(): void
    {
        foreach (self::definitions() as $definition) {
            $level = UserLevel::query()->where('name', $definition['name'])->first();

            if (! $level || $level->isSuperAdminLevel()) {
                continue;
            }

            if ($level->permissions !== null && $level->scope === UserLevel::SCOPE_CLIENT) {
                continue;
            }

            if ($level->permissions === null) {
                $permissions = $level->defaultPermissions();
                $level->forceFill([
                    'permissions' => $permissions,
                    'mobile_permissions' => $level->mobile_permissions ?? $permissions,
                    'scope' => $definition['scope'],
                ])->save();
            }
        }
    }

    private static function reassignLevelUsers(int $fromId, int $toId): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'level_id')) {
            DB::table('users')->where('level_id', $fromId)->update(['level_id' => $toId]);
        }

        if (Schema::hasTable('user_company_memberships')) {
            DB::table('user_company_memberships')
                ->where('user_level_id', $fromId)
                ->update(['user_level_id' => $toId, 'updated_at' => now()]);
        }
    }
}
