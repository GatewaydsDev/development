<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Support\UserLevelAccess;
use App\Support\UserLevelCatalog;
use App\Support\UserLevelConsolidation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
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

    public const CLIENT_PROJECT_MANAGER = 'Client Project Manager';

    public const CLIENT_VIEWER = 'Client Viewer';

    public const CLIENT_COORDINATOR = 'Client Coordinator';

    public const CLIENT_APPROVER = 'Client Admin';

    public const CLIENT_ADMIN = 'Client Admin';

    public const CLIENT_COORDINATOR_LEGACY = 'Client Coordinator / PM';

    public const CLIENT_APPROVER_LEGACY = 'Client Approver / Admin';

    public const FIELD_TECHNICIAN = 'Field Technician / Installer';

    public const JOURNEY_EMPLOYEE = 'Journey Employee';

    public const ESTIMATOR = 'Estimator';

    public const SALES_MANAGER = 'Sales Manager';

    public const SALES_ACCOUNT_MANAGER = 'Sales / Account Manager';

    public const OFFICE_ADMINISTRATOR = 'Office Administrator';

    public const OPERATIONS_BRANCH_MANAGER = 'Operations / Branch Manager';

    /** @var list<string> */
    public const CLIENT_DENIED = [
        'view-users',
        'create-users',
        'update-users',
        'view-company',
        'create-company',
        'update-company',
        'delete-company',
        'manage-access',
        'view-contacts-directory',
        'manage-contacts-directory',
        'manage-follow-ups',
        'manage-price-requests',
        'manage-email-templates',
        'log-communications',
        'manage-notifications',
        'view-projects',
        'create-projects',
        'update-projects',
        'delete-projects',
        'view-project-companies',
        'view-project-addendums',
        'view-project-prices',
        'view-project-revisions',
        'view-leads',
        'view-document-scanner',
        'view-contract-signings',
        'view-contracts',
        'view-bids',
        'create-bids',
        'update-bids',
        'delete-bids',
        'view-bid-page',
        'view-bid-stages',
        'view-bid-revisions',
        'view-quotations',
        'create-quotations',
        'update-quotations',
        'delete-quotations',
        'view-products',
        'create-products',
        'update-products',
        'delete-products',
        'view-services',
        'create-services',
        'update-services',
        'delete-services',
        'view-contractors',
        'create-contractors',
        'update-contractors',
        'delete-contractors',
        'view-employees',
        'create-employees',
        'update-employees',
        'delete-employees',
        'view-work-schedule',
        'view-job-progress',
        'send-quality-control-reports',
        'view-daily-tasks',
        'create-schedule-tasks',
        'update-schedule-tasks',
        'delete-schedule-tasks',
        'view-attendance',
        'view-osha-sections',
        'manage-osha-sections',
        'view-my-schedule',
        'view-takeoffs',
        'create-takeoffs',
        'update-takeoffs',
        'delete-takeoffs',
        'approve-takeoffs',
        'view-takeoff-pricing',
        'export-takeoffs',
        'convert-takeoffs',
        'view-takeoff-list-openings',
        'view-takeoff-list-selling',
        'view-takeoff-drawings',
        'view-takeoff-pricing-method',
        'view-takeoff-openings',
        'view-takeoff-opening-quotes',
        'view-takeoff-opening-products',
        'view-takeoff-summarization',
        'view-takeoff-revisions',
        'view-mailbox',
        'use-internal-chat',
        'view-project-control',
        'view-government-opportunities',
        'view-user-activity',
        'manage-user-defaults',
        'archive-users',
        'review-registrations',
        'unlock-accounts',
        'view-presence',
        'manage-daily-tasks',
        'manage-expenses',
        'manage-print-layouts',
        'correct-records',
        'view-system-updates',
        'view-security-manual',
        'manage-security-manual',
    ];

    public const SCOPE_INTERNAL = 'internal';

    public const SCOPE_CLIENT = 'client';

    public const SCOPE_SYSTEM = 'system';

    /** @var array<string, bool> */
    private static array $levelColumns = [];

    private ?string $resolvedScopeMemo = null;

    private ?bool $clientLevelMemo = null;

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
            self::CLIENT_PROJECT_MANAGER,
            self::CLIENT_VIEWER,
            self::CLIENT_COORDINATOR,
            self::CLIENT_APPROVER,
            self::CLIENT_ADMIN,
            self::CLIENT_COORDINATOR_LEGACY,
            self::CLIENT_APPROVER_LEGACY,
        ];
    }

    /**
     * @return list<string>
     */
    public static function systemNames(): array
    {
        return [
            self::SUPER_ADMIN,
            'Super Administrator',
            self::ADMINISTRATOR,
            self::ADMIN,
            self::SALES_MANAGER,
            self::SUPER_SALES_MANAGER,
            self::SALES_ACCOUNT_MANAGER,
            self::OFFICE_ADMINISTRATOR,
            self::OPERATIONS_BRANCH_MANAGER,
        ];
    }

    public function isClientLevel(): bool
    {
        if ($this->clientLevelMemo !== null) {
            return $this->clientLevelMemo;
        }

        if ($this->resolvedScope() === self::SCOPE_CLIENT) {
            return $this->clientLevelMemo = true;
        }

        if (in_array($this->name, self::clientNames(), true)) {
            return $this->clientLevelMemo = true;
        }

        $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();

        return $this->clientLevelMemo = $parent !== null && in_array($parent->name, self::clientNames(), true);
    }

    public function resolvedScope(): string
    {
        if ($this->resolvedScopeMemo !== null) {
            return $this->resolvedScopeMemo;
        }

        if (self::hasLevelColumn('scope')
            && in_array($this->scope, [self::SCOPE_INTERNAL, self::SCOPE_CLIENT, self::SCOPE_SYSTEM], true)) {
            return $this->resolvedScopeMemo = $this->scope;
        }

        $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();

        return $this->resolvedScopeMemo = UserLevelConsolidation::classifyName($this->name, $parent?->name);
    }

    public static function hasLevelColumn(string $column): bool
    {
        if ((self::$levelColumns[$column] ?? false) === true) {
            return true;
        }

        if (Schema::hasColumn('user_levels', $column)) {
            self::$levelColumns[$column] = true;

            return true;
        }

        return false;
    }

    public function scopeInternal($query)
    {
        return $query->where('scope', self::SCOPE_INTERNAL);
    }

    public function scopeClient($query)
    {
        return $query->where('scope', self::SCOPE_CLIENT);
    }

    public function scopeSystem($query)
    {
        return $query->where('scope', self::SCOPE_SYSTEM);
    }

    public function scopeForEmployees($query)
    {
        return $query->whereIn('scope', [self::SCOPE_INTERNAL, self::SCOPE_SYSTEM])
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('deprecated', false)->orWhereNull('deprecated');
                })->when(
                    self::hasLevelColumn('is_deprecated'),
                    fn ($query) => $query->where(function ($query): void {
                        $query->where('is_deprecated', false)->orWhereNull('is_deprecated');
                    }),
                );
            });
    }

    public function scopeForClientCompanies($query)
    {
        return $query->where('scope', self::SCOPE_CLIENT);
    }

    public static function managesClientTeam(?string $name): bool
    {
        return in_array($name, [
            self::CLIENT_MANAGER,
            self::CLIENT_ADMINISTRATOR,
            self::CLIENT_APPROVER,
            self::CLIENT_ADMIN,
            self::CLIENT_APPROVER_LEGACY,
        ], true);
    }

    public static function clientLevel(string $name): self
    {
        $name = UserLevelCatalog::clientAliases()[$name] ?? $name;
        $level = static::firstOrCreate(['name' => $name]);

        if ($level->permissions === null) {
            $level->forceFill(['permissions' => $level->defaultPermissions()])->save();
        }

        return $level;
    }

    protected $fillable = [
        'uuid',
        'name',
        'scope',
        'deprecated',
        'is_deprecated',
        'is_active',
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
            'deprecated' => 'boolean',
            'is_deprecated' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (UserLevel $userLevel): void {
            $userLevel->uuid ??= (string) Str::uuid();

            if (self::hasLevelColumn('scope')) {
                $userLevel->scope ??= $userLevel->resolvedScope();
            }

            if (self::hasLevelColumn('deprecated')) {
                $userLevel->deprecated ??= false;
            }

            if (self::hasLevelColumn('is_deprecated')) {
                $userLevel->is_deprecated ??= (bool) ($userLevel->deprecated ?? false);
            }

            if (self::hasLevelColumn('is_active')) {
                $userLevel->is_active ??= true;
            }
        });

        static::saving(function (UserLevel $userLevel): void {
            if (self::hasLevelColumn('scope') && in_array($userLevel->name, self::systemNames(), true)) {
                $userLevel->scope = self::SCOPE_SYSTEM;
            }

            if (self::hasLevelColumn('is_deprecated') && self::hasLevelColumn('deprecated')) {
                $userLevel->is_deprecated = (bool) $userLevel->deprecated;
            }

            $userLevel->resolvedScopeMemo = null;
            $userLevel->clientLevelMemo = null;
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
     * @param  Collection<int, array<string, mixed>>  $levels
     * @return list<array<string, mixed>>
     */
    public static function arrange(Collection $levels): array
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
     * @param  Collection<int, array<string, mixed>>  $levels
     * @return Collection<int, array<string, mixed>>
     */
    private static function siblingSort(Collection $levels): Collection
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
     * @return list<array{id: int, uuid: string, name: string, description: string, parent_id: int|null, parent_name: string|null}>
     */
    public static function dropdownChoices(bool $includeSuperAdministrators = true, ?array $scopes = null): array
    {
        return self::query()
            ->with('parent:id,name')
            ->when(
                self::hasLevelColumn('deprecated'),
                fn ($query) => $query->where(function ($query): void {
                    $query->where('deprecated', false)->orWhereNull('deprecated');
                }),
            )
            ->when(
                self::hasLevelColumn('is_deprecated'),
                fn ($query) => $query->where(function ($query): void {
                    $query->where('is_deprecated', false)->orWhereNull('is_deprecated');
                }),
            )
            ->when(
                $scopes !== null && self::hasLevelColumn('scope'),
                fn ($query) => $query->whereIn('scope', $scopes),
            )
            ->when(
                self::hasLevelColumn('is_active'),
                fn ($query) => $query->where(function ($query): void {
                    $query->where('is_active', true)->orWhereNull('is_active');
                }),
            )
            ->orderBy('id')
            ->get()
            ->reject(fn (self $level): bool => ! $includeSuperAdministrators && $level->isSuperAdminLevel())
            ->map(fn (self $level): array => [
                'id' => $level->id,
                'uuid' => $level->uuid,
                'name' => $level->name,
                'description' => UserLevelCatalog::descriptionFor($level->name),
                'scope' => $level->resolvedScope(),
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

        if ($this->isClientLevel() && in_array($permission, self::CLIENT_DENIED, true)) {
            return false;
        }

        if (in_array($this->name, [self::SUPER_SALES_MANAGER, self::SALES_MANAGER, self::SALES_ACCOUNT_MANAGER], true)) {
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

        return in_array($permission, config('access.defaults.'.$this->permissionSourceName(), []), true);
    }

    public function permissionSourceName(): string
    {
        return match ($this->name) {
            self::FIELD_TECHNICIAN, self::JOURNEY_EMPLOYEE => self::EMPLOYEE,
            self::ESTIMATOR => self::PROJECT_MANAGER,
            self::SALES_MANAGER => self::SUPER_SALES_MANAGER,
            self::OFFICE_ADMINISTRATOR, self::OPERATIONS_BRANCH_MANAGER => self::ADMINISTRATOR,
            self::CLIENT_COORDINATOR_LEGACY => self::CLIENT_COORDINATOR,
            self::CLIENT_APPROVER_LEGACY, self::CLIENT_ADMIN => self::CLIENT_APPROVER,
            default => (string) $this->name,
        };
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
        if (in_array($this->name, [self::SUPER_SALES_MANAGER, self::SALES_MANAGER, self::SALES_ACCOUNT_MANAGER], true)) {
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

        $defaults = config('access.defaults.'.$this->permissionSourceName(), []);

        return collect(config('access.permissions', []))
            ->keys()
            ->mapWithKeys(fn (string $permission): array => [
                $permission => in_array($permission, $defaults, true)
                    && ! ($this->isClientLevel() && in_array($permission, self::CLIENT_DENIED, true)),
            ])
            ->all();
    }
}
