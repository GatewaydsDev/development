<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Support\UserLevelAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class UserLevel extends Model
{
    use HasUuidRouteKey;

    public const SUPER_ADMIN = 'Super Admin';

    public const SUPER_SALES_MANAGER = 'Super Sales Manager';

    /** @var list<string> */
    public const SALES_MANAGER_DENIED = [
        'manage-access',
        'view-user-activity',
        'create-users',
        'update-users',
        'archive-users',
    ];

    public const SUPER_ADMIN_ALIASES = [
        self::SUPER_ADMIN,
        'Super Administrator',
    ];

    public const ADMINISTRATOR = 'Administrator';

    public const ADMIN = 'Admin';

    public const FOREMAN = 'Foreman';

    public const EMPLOYEE = 'Employee';

    public const PROJECT_MANAGER = 'Project Manager';

    public const USER = 'User';

    public const VISITOR = 'Visitor';

    public const CLIENT = 'Client';

    public const CLIENT_VIEW = 'Client View';

    public const CLIENT_MANAGER = 'Client Manager';

    public const CLIENT_ADMINISTRATOR = 'Client Administrator';

    /**
     * @return list<string>
     */
    public static function clientNames(): array
    {
        return [
            self::CLIENT,
            self::CLIENT_VIEW,
            self::CLIENT_MANAGER,
            self::CLIENT_ADMINISTRATOR,
        ];
    }

    public function isClientLevel(): bool
    {
        if (in_array($this->name, self::clientNames(), true)) {
            return true;
        }

        $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();

        return $parent !== null && in_array($parent->name, self::clientNames(), true);
    }

    public static function managesClientTeam(?string $name): bool
    {
        return in_array($name, [self::CLIENT_MANAGER, self::CLIENT_ADMINISTRATOR], true);
    }

    public static function clientLevel(string $name): self
    {
        $level = static::firstOrCreate(['name' => $name]);

        if ($level->permissions === null) {
            $level->forceFill(['permissions' => $level->defaultPermissions()])->save();
        }

        return $level;
    }

    protected $fillable = [
        'uuid',
        'name',
        'parent_id',
        'sort_order',
        'permissions',
        'mobile_permissions',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'mobile_permissions' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (UserLevel $userLevel): void {
            $userLevel->uuid ??= (string) Str::uuid();
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'level_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public static function nextSortOrder(?int $parentId, ?int $ignoreId = null): int
    {
        $query = static::query()->when(
            $parentId === null,
            fn ($query) => $query->whereNull('parent_id'),
            fn ($query) => $query->where('parent_id', $parentId),
        );

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        return ((int) $query->max('sort_order')) + 1;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    public static function arrange(\Illuminate\Support\Collection $levels): array
    {
        $categories = self::siblingSort($levels->filter(
            fn (array $level): bool => ($level['parent_id'] ?? null) === null,
        ));
        $children = $levels
            ->filter(fn (array $level): bool => ($level['parent_id'] ?? null) !== null)
            ->groupBy('parent_id');
        $ordered = [];
        $placed = [];

        foreach ($categories as $category) {
            $ordered[] = $category;
            $placed[$category['id']] = true;

            foreach (self::siblingSort($children->get($category['id'], collect())) as $child) {
                $ordered[] = $child;
                $placed[$child['id']] = true;
            }
        }

        foreach (self::siblingSort($levels) as $level) {
            if (! isset($placed[$level['id']])) {
                $ordered[] = $level;
            }
        }

        return array_values($ordered);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $levels
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private static function siblingSort(\Illuminate\Support\Collection $levels): \Illuminate\Support\Collection
    {
        return $levels
            ->sort(function (array $left, array $right): int {
                $order = ((int) ($left['sort_order'] ?? 0)) <=> ((int) ($right['sort_order'] ?? 0));

                return $order !== 0 ? $order : strnatcasecmp((string) $left['name'], (string) $right['name']);
            })
            ->values();
    }

    public function usesDefaultPermissions(): bool
    {
        return $this->permissions === null;
    }

    /**
     * Default means the built-in access for this name. Override means at least
     * one selected permission differs from that access. None means nothing is granted.
     */
    public function grantedPermissionCount(): int
    {
        return collect(array_keys(config('access.permissions', [])))
            ->filter(fn (string $permission): bool => $this->hasPermission($permission))
            ->count();
    }

    public function permissionMode(): string
    {
        if ($this->isSuperAdminLevel()) {
            return 'default';
        }

        $builtin = $this->builtInPermissions();
        $hasBuiltin = collect($builtin)->contains(true);

        if (! is_array($this->permissions)) {
            return $hasBuiltin ? 'default' : 'none';
        }

        $stored = UserLevelAccess::normalize($this->permissions);

        if ($stored === $builtin) {
            return $hasBuiltin ? 'default' : 'none';
        }

        return collect($stored)->contains(true) ? 'override' : 'none';
    }

    /**
     * @return array<string, bool>
     */
    public function builtInPermissions(): array
    {
        $permissions = $this->permissions;
        $mobile = $this->mobile_permissions;
        $this->permissions = null;
        $this->mobile_permissions = null;

        $map = collect(array_keys(config('access.permissions', [])))
            ->mapWithKeys(fn (string $permission): array => [$permission => $this->hasPermission($permission)])
            ->all();

        $this->permissions = $permissions;
        $this->mobile_permissions = $mobile;

        return $map;
    }

    public static function isSuperAdminName(?string $name): bool
    {
        return in_array($name, self::SUPER_ADMIN_ALIASES, true);
    }

    /**
     * @return list<array{id: int, uuid: string, name: string, parent_id: int|null, parent_name: string|null}>
     */
    public static function dropdownChoices(bool $includeSuperAdministrators = true): array
    {
        return self::query()
            ->with('parent:id,name')
            ->orderBy('id')
            ->get()
            ->reject(fn (self $level): bool => ! $includeSuperAdministrators && $level->isSuperAdminLevel())
            ->map(fn (self $level): array => [
                'id' => $level->id,
                'uuid' => $level->uuid,
                'name' => $level->name,
                'parent_id' => $level->parent_id === null ? null : (int) $level->parent_id,
                'parent_name' => $level->parent?->name,
                'sort_order' => (int) ($level->sort_order ?? 0),
            ])
            ->values()
            ->all();
    }

    public function isSuperAdminLevel(): bool
    {
        return self::isSuperAdminName($this->name);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdminLevel()) {
            return true;
        }

        if ($permission === 'view-government-opportunities') {
            return false;
        }

        if ($this->name === self::SUPER_SALES_MANAGER) {
            if (in_array($permission, self::SALES_MANAGER_DENIED, true)) {
                return false;
            }

            if (is_array($this->permissions) && array_key_exists($permission, $this->permissions)) {
                return (bool) $this->permissions[$permission];
            }

            return $permission !== 'correct-records';
        }

        if ($permission === 'view-daily-tasks') {
            $managesDailyTasks = is_array($this->permissions) && array_key_exists('manage-daily-tasks', $this->permissions)
                ? (bool) $this->permissions['manage-daily-tasks']
                : in_array('manage-daily-tasks', config("access.defaults.{$this->name}", []), true);

            if ($managesDailyTasks) {
                return true;
            }
        }

        if ($permission === 'view-osha-sections') {
            $managesOsha = is_array($this->permissions) && array_key_exists('manage-osha-sections', $this->permissions)
                ? (bool) $this->permissions['manage-osha-sections']
                : in_array('manage-osha-sections', config("access.defaults.{$this->name}", []), true);

            if ($managesOsha) {
                return true;
            }
        }

        if ($permission === 'view-mailbox') {
            if (is_array($this->permissions) && array_key_exists($permission, $this->permissions)) {
                return (bool) $this->permissions[$permission];
            }

            return ! $this->isClientLevel();
        }

        if (is_array($this->permissions) && array_key_exists($permission, $this->permissions)) {
            return (bool) $this->permissions[$permission];
        }

        if (
            in_array($permission, ['view-users', 'create-users', 'update-users'], true)
            && is_array($this->permissions)
            && array_key_exists('manage-users', $this->permissions)
        ) {
            return (bool) $this->permissions['manage-users'];
        }

        return in_array($permission, config("access.defaults.{$this->name}", []), true);
    }

    public function hasMobilePermission(string $permission): bool
    {
        if ($this->isSuperAdminLevel()) {
            return true;
        }

        if (! $this->hasPermission($permission)) {
            return false;
        }

        if (is_array($this->mobile_permissions) && array_key_exists($permission, $this->mobile_permissions)) {
            return (bool) $this->mobile_permissions[$permission];
        }

        return true;
    }

    /**
     * @return array<string, bool>
     */
    public function defaultPermissions(): array
    {
        if ($this->name === self::SUPER_SALES_MANAGER) {
            return collect(config('access.permissions', []))
                ->keys()
                ->mapWithKeys(fn (string $permission): array => [
                    $permission => ! in_array($permission, [
                        'view-government-opportunities',
                        'correct-records',
                        ...self::SALES_MANAGER_DENIED,
                    ], true),
                ])
                ->all();
        }

        $defaults = config("access.defaults.{$this->name}", []);

        return collect(config('access.permissions', []))
            ->keys()
            ->mapWithKeys(fn (string $permission): array => [
                $permission => in_array($permission, $defaults, true),
            ])
            ->all();
    }
}
