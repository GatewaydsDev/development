<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use App\Services\UserActivityArchiver;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reads the Users-category views on MySQL and PostgreSQL. SQLite tests keep the Eloquent path.
 */
class UserViews
{
    private static ?bool $available = null;

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }

        if (! in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            return self::$available = false;
        }

        $found = DB::select(
            'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
            [self::viewSchema(), 'user_management_listing'],
        );

        return self::$available = $found !== [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function managementIndex(Request $request): ?array
    {
        if (! self::available()) {
            return null;
        }

        $actor = $request->user();
        $search = (string) $request->query('search', '');
        $canSeeHistory = (bool) $actor?->can('update-users');
        $canReviewRegistrations = (bool) $actor?->hasPermission('review-registrations');
        $canArchiveUsers = (bool) $actor?->hasPermission('archive-users');
        $archived = $canArchiveUsers && $request->boolean('archived');
        $canManageMicrosoft = (bool) $actor?->managesMicrosoft365();

        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [5, 10, 25, 50], true) ? $perPage : 10;

        $users = self::visible(DB::table('user_management_listing'), $actor)
            ->when($archived, fn ($query) => $query->whereNotNull('deleted_at'), fn ($query) => $query->whereNull('deleted_at'))
            ->whereNull('client_company_id')
            ->when($search !== '', fn ($query) => self::searchPeople($query, $search))
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (object $row): array => self::listingRow($row, $actor, $canSeeHistory, $canManageMicrosoft));

        return [
            'registrationRequests' => $canReviewRegistrations ? self::registrations() : [],
            'registrationLevels' => $canReviewRegistrations ? RegistrationApproval::levelOptions() : [],
            'blockLogs' => $canSeeHistory ? self::recentBlockLogs($actor) : [],
            'canArchiveUsers' => $canArchiveUsers,
            'filters' => [
                'search' => $search,
                'archived' => $archived,
            ],
            'clientGroups' => $archived ? [] : self::clientGroups($actor, $search, $canSeeHistory, $canManageMicrosoft),
            'canManageMicrosoft' => $canManageMicrosoft,
            'statistics' => self::directoryStats($actor),
            'users' => $users,
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function directoryStats(?User $actor): array
    {
        $row = self::visible(DB::table('user_management_listing'), $actor)
            ->selectRaw(self::directoryStatsSelect().',
                COUNT(DISTINCT CASE WHEN deleted_at IS NULL AND client_company_id IS NOT NULL THEN client_company_id END) AS client_companies
            ')
            ->first();

        return self::directoryStatsPayload($row, (int) ($row->client_companies ?? 0));
    }

    public static function directoryStatsSelect(): string
    {
        return "
            SUM(CASE WHEN deleted_at IS NULL AND account_status = 'active' THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN deleted_at IS NULL AND account_status = 'blocked' THEN 1 ELSE 0 END) AS blocked,
            SUM(CASE WHEN deleted_at IS NULL AND account_status = 'deactivated' THEN 1 ELSE 0 END) AS deactivated,
            SUM(CASE WHEN deleted_at IS NULL AND account_status NOT IN ('active', 'blocked', 'deactivated') THEN 1 ELSE 0 END) AS other_status,
            SUM(CASE WHEN deleted_at IS NOT NULL THEN 1 ELSE 0 END) AS archived,
            SUM(CASE WHEN deleted_at IS NULL AND last_login_at IS NULL THEN 1 ELSE 0 END) AS never_signed_in,
            SUM(CASE WHEN deleted_at IS NULL AND last_login_device = 'website' THEN 1 ELSE 0 END) AS website,
            SUM(CASE WHEN deleted_at IS NULL AND last_login_device = 'mobile' THEN 1 ELSE 0 END) AS mobile,
            SUM(CASE WHEN deleted_at IS NULL AND last_login_device = 'tablet' THEN 1 ELSE 0 END) AS tablet,
            SUM(CASE WHEN deleted_at IS NULL AND last_login_at IS NOT NULL AND (last_login_device IS NULL OR last_login_device NOT IN ('website', 'mobile', 'tablet')) THEN 1 ELSE 0 END) AS no_device
        ";
    }

    /**
     * @return array<string, int>
     */
    public static function directoryStatsPayload(?object $row, int $clientCompanies): array
    {
        $active = (int) ($row->active ?? 0);
        $blocked = (int) ($row->blocked ?? 0);
        $deactivated = (int) ($row->deactivated ?? 0);
        $other = (int) ($row->other_status ?? 0);
        $archived = (int) ($row->archived ?? 0);

        return [
            'active' => $active,
            'blocked' => $blocked,
            'deactivated' => $deactivated,
            'other_status' => $other,
            'archived' => $archived,
            'total' => $active + $blocked + $deactivated + $other + $archived,
            'current' => $active + $blocked + $deactivated + $other,
            'never_signed_in' => (int) ($row->never_signed_in ?? 0),
            'website' => (int) ($row->website ?? 0),
            'mobile' => (int) ($row->mobile ?? 0),
            'tablet' => (int) ($row->tablet ?? 0),
            'no_device' => (int) ($row->no_device ?? 0),
            'client_companies' => $clientCompanies,
            'pending_signups' => (int) DB::table('registration_requests')->where('status', 'pending')->count(),
        ];
    }

    /**
     * @return array{managedUser: array<string, mixed>, clientCompany: array<string, mixed>|null}|null
     */
    public static function editForm(int $userId, ?User $actor): ?array
    {
        if (! self::available()) {
            return null;
        }

        $source = UserProcedure::viewAvailable() ? 'v_user_information' : 'user_management_form';

        if ($source === 'v_user_information') {
            UserProcedure::prepareKey();
        }

        $row = DB::table($source)->where('id', $userId)->whereNull('deleted_at')->first();

        if ($row === null) {
            return null;
        }

        $level = self::levelFromRow($row);
        $canManageMicrosoft = (bool) $actor?->managesMicrosoft365();
        $superAdmin = self::rowIsSuperAdmin($row);

        return [
            'clientCompany' => filled($row->client_company_uuid) ? [
                'uuid' => $row->client_company_uuid,
                'name' => $row->client_company_name,
                'is_master' => (bool) $row->client_company_is_master,
                'members' => array_map(fn (array $member): array => [
                    'uuid' => $member['uuid'] ?? null,
                    'name' => $member['name'] ?? null,
                    'email' => $member['email'] ?? null,
                    'role' => $member['role'] ?? 'viewer',
                    'last_login_at' => $member['last_login_on'] ?? null,
                    'is_current' => (bool) ($member['is_current'] ?? false),
                ], self::json($row->client_company_members)),
            ] : null,
            'managedUser' => [
                'id' => (int) $row->id,
                'uuid' => $row->uuid,
                'name' => $row->name,
                'company_name' => $superAdmin ? 'Gateway Door Systems' : $row->company_name,
                'job_title' => $row->job_title,
                'timezone' => $row->timezone ?? null,
                'employee_uuid' => $row->employee_uuid ?? null,
                'email' => $row->email,
                'microsoft_mailbox' => $canManageMicrosoft ? $row->microsoft_mailbox : null,
                'microsoft_tenant_id' => $canManageMicrosoft ? $row->microsoft_tenant_id : null,
                'microsoft_client_id' => $canManageMicrosoft ? $row->microsoft_client_id : null,
                'microsoft_client_secret_id' => $canManageMicrosoft ? $row->microsoft_client_secret_id : null,
                'microsoft_client_secret_saved' => $canManageMicrosoft && (bool) $row->microsoft_secret_saved,
                'avatar_url' => self::avatarUrl($row->avatar),
                'initials' => self::initials($row->name),
                'date_of_birth' => $row->date_of_birth_on,
                'language_id' => $row->language_id ? (int) $row->language_id : null,
                'preferred_language' => $row->language_name ? [
                    'id' => (int) $row->language_id,
                    'name' => $row->language_name,
                    'abbreviation' => $row->language_abbreviation,
                ] : null,
                'status' => $row->account_status,
                'can_change_status' => $actor instanceof User
                    && $actor->can('update-users')
                    && $actor->id !== (int) $row->id
                    && ! $superAdmin,
                'level_id' => $row->level_id ? (int) $row->level_id : null,
                'level' => $row->level_name ? [
                    'id' => (int) $row->level_id,
                    'uuid' => $row->level_uuid,
                    'name' => $row->level_name,
                ] : null,
                'permission_overrides' => self::json($row->permission_overrides),
                'mobile_permission_overrides' => self::json($row->mobile_permission_overrides),
                'level_permissions' => collect(config('access.permissions', []))
                    ->keys()
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => $level?->hasPermission($permission) ?? false,
                    ]),
                'level_mobile_permissions' => collect(config('access.permissions', []))
                    ->keys()
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => $level?->hasMobilePermission($permission) ?? false,
                    ]),
                'emails' => array_map(fn (array $email): array => [
                    'email' => $email['email'] ?? '',
                    'is_primary' => (bool) ($email['is_primary'] ?? false),
                    'is_two_factor' => (bool) ($email['is_two_factor'] ?? false),
                ], self::json($row->contact_emails)),
                'phones' => array_map(fn (array $phone): array => [
                    'country' => $phone['country'] ?: 'US',
                    'phone' => $phone['phone'] ?? '',
                    'is_primary' => (bool) ($phone['is_primary'] ?? false),
                ], self::json($row->contact_phones)),
            ],
        ];
    }

    /**
     * @return list<array{id: int, uuid: string, name: string, parent_id: int|null, parent_name: string|null}>|null
     */
    public static function levelChoices(): ?array
    {
        if (! self::available()) {
            return null;
        }

        return DB::table('user_level_options')
            ->orderBy('id')
            ->get(['id', 'uuid', 'name', 'parent_id', 'parent_name'])
            ->map(fn (object $level): array => [
                'id' => (int) $level->id,
                'uuid' => $level->uuid,
                'name' => $level->name,
                'parent_id' => $level->parent_id === null ? null : (int) $level->parent_id,
                'parent_name' => $level->parent_name,
            ])
            ->all();
    }

    /**
     * Categories for the user-level screens, with subcategories and users stored as JSON on the view.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function levelDirectory(): ?array
    {
        if (! self::levelDirectoryAvailable()) {
            return null;
        }

        return DB::table('user_level_directory')
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get()
            ->map(fn (object $row): array => self::levelCard($row))
            ->all();
    }

    public static function levelRecord(string $uuid): ?object
    {
        if (! self::levelDirectoryAvailable()) {
            return null;
        }

        return DB::table('user_level_directory')->where('uuid', $uuid)->first();
    }

    /**
     * @return list<array{uuid: string, name: string}>|null
     */
    public static function levelCategories(?string $ignoreUuid = null): ?array
    {
        if (! self::levelDirectoryAvailable()) {
            return null;
        }

        return DB::table('user_level_directory')
            ->whereNull('parent_id')
            ->when($ignoreUuid, fn ($query) => $query->where('uuid', '!=', $ignoreUuid))
            ->orderBy('name')
            ->get(['uuid', 'name'])
            ->reject(fn (object $row): bool => UserLevel::isSuperAdminName($row->name))
            ->map(fn (object $row): array => [
                'uuid' => $row->uuid,
                'name' => $row->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function levelCard(object $row): array
    {
        $subcategories = collect(self::json($row->subcategories ?? null))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(fn (array $child): array => [
                'uuid' => $child['uuid'] ?? null,
                'name' => $child['name'] ?? '',
                'kind' => 'subcategory',
                'locked' => UserLevel::isSuperAdminName($child['name'] ?? null),
                'parent_name' => $row->name,
                'users_count' => (int) ($child['users_count'] ?? 0),
                'permission_mode' => $child['permission_mode'] ?? 'default',
                'created_on' => $child['created_on'] ?? null,
                'updated_on' => $child['updated_on'] ?? null,
                'children' => [],
            ])
            ->all();

        return [
            'uuid' => $row->uuid,
            'name' => $row->name,
            'kind' => $row->parent_id === null ? 'category' : 'subcategory',
            'locked' => UserLevel::isSuperAdminName($row->name),
            'parent_name' => $row->parent_name,
            'parent' => filled($row->parent_uuid ?? null) ? [
                'uuid' => $row->parent_uuid,
                'name' => $row->parent_name,
            ] : null,
            'users_count' => (int) $row->users_count,
            'children_count' => (int) ($row->subcategories_count ?? count($subcategories)),
            'permission_mode' => $row->permission_mode,
            'created_on' => $row->created_on,
            'updated_on' => $row->updated_on,
            'users' => collect(self::json($row->users ?? null))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->map(fn (array $user): array => [
                    'uuid' => $user['uuid'] ?? null,
                    'name' => $user['name'] ?? '',
                    'email' => $user['email'] ?? null,
                    'created_on' => $user['created_on'] ?? null,
                ])
                ->all(),
            'children' => $row->parent_id === null ? $subcategories : [],
        ];
    }

    public static function levelDirectoryAvailable(): bool
    {
        return self::available() && self::viewExists('user_level_directory');
    }

    /**
     * @return Collection<int, UserLevel>|null
     */
    public static function accessLevels(): ?Collection
    {
        if (! self::available()) {
            return null;
        }

        $orders = Schema::hasColumn('user_levels', 'sort_order')
            ? DB::table('user_levels')->pluck('sort_order', 'id')
            : collect();
        $scopes = Schema::hasColumn('user_levels', 'scope')
            ? DB::table('user_levels')->pluck('scope', 'id')
            : collect();

        return DB::table('user_level_options')
            ->orderBy('id')
            ->get()
            ->map(function (object $row) use ($orders, $scopes): UserLevel {
                $level = new UserLevel;
                $level->forceFill([
                    'id' => (int) $row->id,
                    'uuid' => $row->uuid,
                    'name' => $row->name,
                    'parent_id' => isset($row->parent_id) && $row->parent_id !== null ? (int) $row->parent_id : null,
                    'sort_order' => (int) ($orders[$row->id] ?? 0),
                    'scope' => $scopes[$row->id] ?? null,
                    'permissions' => self::json($row->permissions) ?: null,
                    'mobile_permissions' => self::json($row->mobile_permissions) ?: null,
                ]);
                $level->exists = true;
                $level->setAttribute('users_count', (int) $row->users_count);
                $level->setAttribute('parent_name', $row->parent_name ?? null);

                return $level;
            });
    }

    /**
     * @return list<array{id: int, name: string, abbreviation: string}>|null
     */
    public static function languageChoices(): ?array
    {
        if (! self::available()) {
            return null;
        }

        return DB::table('user_language_options')
            ->orderBy('name')
            ->get(['id', 'name', 'abbreviation'])
            ->map(fn (object $language): array => [
                'id' => (int) $language->id,
                'name' => $language->name,
                'abbreviation' => $language->abbreviation,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>|null
     */
    public static function positions(): ?array
    {
        if (! self::available()) {
            return null;
        }

        $names = DB::table('user_position_options')
            ->pluck('name')
            ->map(fn (mixed $name): string => trim((string) $name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->sort(fn (string $left, string $right): int => strcasecmp($left, $right))
            ->values();

        return $names
            ->map(fn (string $name, int $index): array => [
                'id' => $index + 1,
                'name' => $name,
            ])
            ->all();
    }

    /**
     * @return list<array{uuid: string, name: string}>|null
     */
    public static function companyChoices(): ?array
    {
        if (! self::available()) {
            return null;
        }

        return DB::table('user_company_options')
            ->get(['uuid', 'name'])
            ->map(fn (object $company): array => [
                'uuid' => $company->uuid,
                'name' => $company->name,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * @return array{password: ?string, level_id: ?int, language_id: ?int}|null
     */
    public static function defaultChoices(): ?array
    {
        if (! self::available()) {
            return null;
        }

        $row = DB::table('user_defaults_overview')->first();

        return [
            'password' => UserDefaults::password(),
            'level_id' => $row && $row->level_id ? (int) $row->level_id : null,
            'language_id' => $row && $row->language_id ? (int) $row->language_id : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function activityPage(Request $request): ?array
    {
        if (! self::available()) {
            return null;
        }

        $search = (string) $request->query('search', '');
        $viewingArchive = $request->boolean('archive');
        $source = $viewingArchive ? 'archive' : 'live';
        $period = self::activityPeriod($request);
        $view = self::activityPeriodView();

        $base = DB::table($view)->where('source', $source);
        self::constrainActivityPeriod($base, $period['days'], $view === 'user_activity_period');
        $filtered = (clone $base)->when($search !== '', fn ($query) => self::searchActivities($query, $search));

        return [
            'filters' => [
                'search' => $search,
                'archive' => $viewingArchive,
                'period' => $period['key'],
                'period_label' => $period['label'],
            ],
            'archiveCount' => DB::table('user_activity_listing')->where('source', 'archive')->count(),
            'retentionMonths' => UserActivityArchiver::RETENTION_MONTHS,
            'stats' => self::activityStats($filtered),
            'activities' => self::activityGroups($request, $filtered),
        ];
    }

    /**
     * @return array{key: string, days: int|null, label: string}
     */
    public static function activityPeriod(Request $request): array
    {
        $raw = strtolower(trim((string) $request->query('period', '10')));

        if ($raw === 'all') {
            return [
                'key' => 'all',
                'days' => null,
                'label' => 'All activity',
            ];
        }

        if (! preg_match('/^\d+$/', $raw)) {
            $raw = '10';
        }

        $days = (int) $raw;

        if ($days < 1) {
            $days = 10;
        }

        $days = min($days, 3650);

        return [
            'key' => (string) $days,
            'days' => $days,
            'label' => 'Last '.$days.' '.($days === 1 ? 'day' : 'days'),
        ];
    }

    /**
     * @param  Builder|\Illuminate\Database\Eloquent\Builder<UserActivity>  $query
     */
    public static function constrainActivityPeriod(object $query, ?int $days, bool $useViewColumn = false): void
    {
        if ($days === null) {
            return;
        }

        if ($useViewColumn) {
            $query->where('days_ago', '<=', $days);

            return;
        }

        $query->where('occurred_at', '>=', now()->subDays($days)->startOfDay());
    }

    private static function activityPeriodView(): string
    {
        $found = DB::select(
            'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
            [DB::getDatabaseName(), 'user_activity_period'],
        );

        return $found !== [] ? 'user_activity_period' : 'user_activity_listing';
    }

    /**
     * One pass over the activity view (or the activity table) so the counts add up.
     *
     * @param  Builder|\Illuminate\Database\Eloquent\Builder<UserActivity>  $query
     * @return array<string, int>
     */
    public static function activityStats($query): array
    {
        $today = now()->startOfDay();
        $week = now()->subDays(7)->startOfDay();
        $impersonated = match (DB::getDriverName()) {
            'pgsql' => "SUM(CASE WHEN COALESCE(metadata->>'impersonator_name', '') <> '' THEN 1 ELSE 0 END)",
            'mysql', 'mariadb' => "SUM(CASE WHEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.impersonator_name')), '') <> '' THEN 1 ELSE 0 END)",
            default => "SUM(CASE WHEN COALESCE(json_extract(metadata, '$.impersonator_name'), '') <> '' THEN 1 ELSE 0 END)",
        };

        $row = (clone $query)->reorder()->selectRaw(
            "COUNT(*) as total,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as logins,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as page_views,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as created,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as updated,
            SUM(CASE WHEN event_type = ? THEN 1 ELSE 0 END) as deleted,
            COUNT(DISTINCT user_id) as people,
            SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) as removed_user_events,
            {$impersonated} as impersonated,
            SUM(CASE WHEN occurred_at >= ? THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN occurred_at >= ? AND occurred_at < ? THEN 1 ELSE 0 END) as recent,
            SUM(CASE WHEN occurred_at < ? OR occurred_at IS NULL THEN 1 ELSE 0 END) as earlier",
            [
                UserActivity::TYPE_LOGIN,
                UserActivity::TYPE_PAGE_VIEW,
                UserActivity::TYPE_RECORD_CREATED,
                UserActivity::TYPE_RECORD_UPDATED,
                UserActivity::TYPE_RECORD_DELETED,
                $today,
                $week,
                $today,
                $week,
            ],
        )->first();

        $total = (int) ($row->total ?? 0);
        $logins = (int) ($row->logins ?? 0);
        $pageViews = (int) ($row->page_views ?? 0);
        $created = (int) ($row->created ?? 0);
        $updated = (int) ($row->updated ?? 0);
        $deleted = (int) ($row->deleted ?? 0);

        return [
            'total' => $total,
            'logins' => $logins,
            'page_views' => $pageViews,
            'created' => $created,
            'updated' => $updated,
            'deleted' => $deleted,
            'other' => max(0, $total - $logins - $pageViews - $created - $updated - $deleted),
            'people' => (int) ($row->people ?? 0),
            'removed_user_events' => (int) ($row->removed_user_events ?? 0),
            'impersonated' => (int) ($row->impersonated ?? 0),
            'today' => (int) ($row->today ?? 0),
            'recent' => (int) ($row->recent ?? 0),
            'earlier' => (int) ($row->earlier ?? 0),
        ];
    }

    /**
     * @param  Builder  $filtered
     */
    private static function activityGroups(Request $request, $filtered): LengthAwarePaginator
    {
        $perPage = 10;
        $page = max(1, (int) $request->query('page', 1));
        $summaries = (clone $filtered)
            ->selectRaw('user_id, MAX(user_name) as user_name, MAX(user_email) as user_email, MAX(user_last_login_on) as user_last_login_on, COUNT(*) as events_count, MAX(occurred_at) as latest_at')
            ->groupBy('user_id')
            ->orderByDesc('latest_at')
            ->get();

        $groups = $summaries->forPage($page, $perPage)->values()->map(function (object $summary) use ($filtered): array {
            $events = (clone $filtered)
                ->when(
                    $summary->user_id === null,
                    fn ($query) => $query->whereNull('user_id'),
                    fn ($query) => $query->where('user_id', $summary->user_id),
                )
                ->orderByDesc('occurred_at')
                ->limit(40)
                ->get()
                ->map(fn (object $activity): array => self::activityEvent($activity));
            $latest = $events->first();

            return [
                'key' => $summary->user_id === null ? 'deleted' : (string) $summary->user_id,
                'user' => $summary->user_id ? [
                    'id' => (int) $summary->user_id,
                    'name' => $summary->user_name,
                    'email' => $summary->user_email,
                    'last_login_at' => $summary->user_last_login_on,
                ] : null,
                'events_count' => (int) $summary->events_count,
                'latest_at' => $latest['occurred_at'] ?? null,
                'latest_action' => $latest['action'] ?? null,
                'latest_page' => $latest['page_name'] ?? null,
                'activities' => $events->all(),
            ];
        });

        return new LengthAwarePaginator(
            $groups->all(),
            $summaries->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function activityEvent(object $activity): array
    {
        return [
            'id' => (int) $activity->id,
            'event_type' => $activity->event_type,
            'action' => $activity->action,
            'page_name' => $activity->page_name,
            'description' => $activity->description,
            'route_name' => $activity->route_name,
            'method' => $activity->method,
            'path' => $activity->path,
            'url' => $activity->url ?? null,
            'ip_address' => $activity->ip_address,
            'user_agent' => $activity->user_agent ?? null,
            'subject_type' => $activity->subject_name ?: null,
            'subject_id' => $activity->subject_id ? (int) $activity->subject_id : null,
            'occurred_at' => $activity->occurred_on,
            'metadata' => self::json($activity->metadata) ?: null,
        ];
    }

    /**
     * @return Collection<int, object>|null
     */
    public static function presenceRows(): ?Collection
    {
        if (! self::available()) {
            return null;
        }

        return DB::table('user_presence_listing')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, object>|null
     */
    public static function presenceActivities(int $userId, Carbon $from, ?string $eventType): ?Collection
    {
        if (! self::available()) {
            return null;
        }

        return DB::table('user_activity_listing')
            ->where('source', 'live')
            ->where('user_id', $userId)
            ->where('occurred_at', '>=', $from)
            ->when($eventType, fn ($query, string $eventType) => $query->where('event_type', $eventType))
            ->orderByDesc('occurred_at')
            ->limit(500)
            ->get();
    }

    /**
     * @return list<string>|null
     */
    public static function presenceEventTypes(int $userId, Carbon $from): ?array
    {
        if (! self::available()) {
            return null;
        }

        return DB::table('user_activity_listing')
            ->where('source', 'live')
            ->where('user_id', $userId)
            ->where('occurred_at', '>=', $from)
            ->whereNotNull('event_type')
            ->distinct()
            ->orderBy('event_type')
            ->pluck('event_type')
            ->map(fn (mixed $type): string => (string) $type)
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function registrations(): array
    {
        return DB::table('user_registration_listing')
            ->orderByRaw("status = 'pending' desc")
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(function (object $registration): array {
                $expiresAt = $registration->expires_at ? Carbon::parse($registration->expires_at) : null;
                $expired = $registration->status === RegistrationRequest::EXPIRED
                    || ($registration->status === RegistrationRequest::APPROVED && $expiresAt?->isPast());

                return [
                    'id' => (int) $registration->id,
                    'name' => $registration->name,
                    'email' => $registration->email,
                    'status' => $expired ? RegistrationRequest::EXPIRED : $registration->status,
                    'level' => $registration->role ? RegistrationApproval::levelLabel($registration->role) : null,
                    'role' => $registration->role,
                    'ip_address' => $registration->ip_address,
                    'requested_at' => $registration->requested_on,
                    'approve_url' => route('register.approve', $registration->id),
                    'deny_url' => route('register.deny', $registration->id),
                    'reopen_url' => route('register.reopen', $registration->id),
                ];
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function recentBlockLogs(?User $actor): array
    {
        return DB::table('user_block_log_listing')
            ->orderByDesc('blocked_sort')
            ->limit(25)
            ->get()
            ->map(fn (object $log): array => self::blockLog($log) + [
                'user_status' => $log->account_status,
                'can_change_status' => $actor instanceof User
                    && $actor->can('update-users')
                    && $actor->id !== (int) $log->user_id
                    && $log->deleted_at === null
                    && ! self::rowIsSuperAdmin($log),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function clientGroups(?User $actor, string $search, bool $canSeeHistory, bool $canManageMicrosoft): array
    {
        $rows = self::visible(DB::table('user_management_listing'), $actor)
            ->whereNull('deleted_at')
            ->whereNotNull('client_company_id')
            ->orderBy('name')
            ->get();

        return $rows
            ->groupBy('client_company_id')
            ->filter(function (Collection $members) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                $company = (string) $members->first()->client_company_name;
                if (str_contains(mb_strtolower($company), mb_strtolower($search))) {
                    return true;
                }

                return $members->contains(fn (object $member): bool => self::personMatches($member, $search));
            })
            ->map(function (Collection $members) use ($actor, $canSeeHistory, $canManageMicrosoft): array {
                $company = $members->first();
                $sorted = $members->sortByDesc(fn (object $member): int => (int) $member->client_company_is_master)->values();

                return [
                    'uuid' => $company->client_company_uuid,
                    'name' => $company->client_company_name,
                    'members' => $sorted->map(fn (object $member): array => self::listingRow($member, $actor, $canSeeHistory, $canManageMicrosoft) + [
                        'client_role' => $member->client_company_is_master
                            ? 'master'
                            : (UserLevel::managesClientTeam($member->level_name) ? 'manager' : 'viewer'),
                    ])->all(),
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Employees that can be connected to a user. An employee already connected to someone else is left out.
     *
     * @return list<array{uuid: string, name: string, email: string|null, job_title: string|null, department: string|null, status: string|null, status_label: string}>|null
     */
    public static function employeeChoices(?int $userId = null): ?array
    {
        if (! self::available() || ! self::viewExists('user_employee_options')) {
            return null;
        }

        return DB::table('user_employee_options')
            ->where(function ($query) use ($userId): void {
                $query->whereNull('user_id');

                if ($userId !== null) {
                    $query->orWhere('user_id', $userId);
                }
            })
            ->orderBy('name')
            ->get()
            ->map(fn (object $employee): array => [
                'uuid' => $employee->uuid,
                'name' => $employee->name,
                'email' => $employee->email,
                'job_title' => $employee->job_title,
                'department' => $employee->department,
                'status' => $employee->employment_status,
                'status_label' => Employee::statusLabel($employee->employment_status),
            ])
            ->all();
    }

    /**
     * @return array{uuid: string, name: string, job_title: string|null, status: string|null, status_label: string}|null
     */
    private static function employeeLink(object $row): ?array
    {
        if (! filled($row->employee_uuid ?? null)) {
            return null;
        }

        return [
            'uuid' => $row->employee_uuid,
            'name' => trim((string) ($row->employee_name ?? '')),
            'job_title' => $row->employee_job_title ?? null,
            'status' => $row->employee_status ?? null,
            'status_label' => Employee::statusLabel($row->employee_status ?? null),
        ];
    }

    private static function viewSchema(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'public' : (string) DB::getDatabaseName();
    }

    private static function viewExists(string $name): bool
    {
        $found = DB::select(
            'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
            [self::viewSchema(), $name],
        );

        return $found !== [];
    }

    /**
     * @return array{timezone: string|null, timezone_country: string|null, timezone_city: string|null}
     */
    private static function timezoneFields(mixed $timezone): array
    {
        $zone = UserTimezones::describe($timezone);

        return [
            'timezone' => $zone['id'],
            'timezone_country' => $zone['country'],
            'timezone_city' => $zone['city'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function listingRow(object $row, ?User $actor, bool $canSeeHistory, bool $canManageMicrosoft): array
    {
        $superAdmin = self::rowIsSuperAdmin($row);
        $phone = trim(((UserContacts::COUNTRIES[$row->primary_phone_country]['name'] ?? '').' '.$row->primary_phone));

        return [
            'company_name' => $superAdmin
                ? 'Gateway Door Systems'
                : ($row->client_company_name ?: ($row->company_name ?? null)),
            'id' => (int) $row->id,
            'uuid' => $row->uuid,
            'name' => $row->name,
            'email' => $row->email,
            'job_title' => $row->job_title,
            ...self::timezoneFields($row->timezone ?? null),
            'employee' => self::employeeLink($row),
            'microsoft_mailbox' => $canManageMicrosoft ? $row->microsoft_mailbox : null,
            'microsoft_app_ready' => $canManageMicrosoft && $superAdmin && (bool) $row->microsoft_secret_saved,
            'primary_email' => $row->primary_email,
            'primary_phone' => $phone !== '' ? $phone : null,
            'avatar_url' => self::avatarUrl($row->avatar),
            'initials' => self::initials($row->name),
            'date_of_birth' => $row->date_of_birth_on,
            'preferred_language' => $row->language_name ? [
                'id' => (int) $row->language_id,
                'name' => $row->language_name,
                'abbreviation' => $row->language_abbreviation,
            ] : null,
            'level' => $row->level_name ? [
                'id' => (int) $row->level_id,
                'uuid' => $row->level_uuid,
                'name' => $row->level_name,
            ] : null,
            'status' => $row->account_status,
            'can_change_status' => $actor instanceof User
                && $actor->can('update-users')
                && $actor->id !== (int) $row->id
                && ! $superAdmin,
            'can_archive' => $row->deleted_at === null
                && $actor instanceof User
                && $actor->hasPermission('archive-users')
                && $actor->id !== (int) $row->id
                && ! $superAdmin,
            'archived' => $row->deleted_at !== null,
            'block_history' => $canSeeHistory
                ? collect(self::json($row->block_logs))
                    ->sortByDesc(fn (array $log): int => (int) ($log['id'] ?? 0))
                    ->map(fn (array $log): array => self::blockLog((object) $log))
                    ->values()
                    ->all()
                : [],
            'created_at' => $row->created_on,
            'last_login_at' => $row->last_login_on,
            'last_login_device' => $row->last_login_device,
            'activity' => $actor?->hasPermission('view-user-activity')
                ? self::activityItems($row->recent_activity ?? null)
                : null,
        ];
    }

    /**
     * @return list<array{event: string, label: string, occurred_on: string, impersonator: string|null}>
     */
    private static function activityItems(mixed $value): array
    {
        return collect(self::json($value))
            ->filter(fn (mixed $item): bool => is_array($item))
            ->sortByDesc(fn (array $item): string => (string) ($item['sort_at'] ?? ''))
            ->take(6)
            ->map(function (array $item): array {
                $event = (string) ($item['event'] ?? '');
                $label = trim((string) ($item['label'] ?? ''));

                $text = match ($event) {
                    'login' => 'Signed in',
                    'record_created' => $label !== '' ? "Created {$label}" : 'Created a record',
                    'record_updated' => $label !== '' ? "Updated {$label}" : 'Updated a record',
                    'record_deleted' => $label !== '' ? "Deleted {$label}" : 'Deleted a record',
                    default => $label !== '' ? $label : 'Opened a page',
                };

                $impersonator = trim((string) ($item['impersonator'] ?? ''));

                return [
                    'event' => $event,
                    'label' => $text,
                    'occurred_on' => (string) ($item['occurred_on'] ?? ''),
                    'impersonator' => $impersonator !== '' ? $impersonator : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function blockLog(object $log): array
    {
        return [
            'id' => (int) $log->id,
            'user_id' => (int) $log->user_id,
            'name' => $log->name,
            'email' => $log->email,
            'kind' => $log->kind,
            'source' => $log->source,
            'blocked_by' => $log->blocked_by,
            'reason' => $log->reason,
            'release_reason' => $log->release_reason,
            'attempts' => (int) $log->attempts,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'emails_sent' => (int) $log->emails_sent,
            'blocked_at' => $log->blocked_at,
            'released_at' => $log->released_at,
            'released_by' => $log->released_by,
            'release_method' => $log->release_method,
        ];
    }

    private static function levelFromRow(object $row): ?UserLevel
    {
        if (! $row->level_id) {
            return null;
        }

        $level = new UserLevel;
        $level->forceFill([
            'id' => (int) $row->level_id,
            'uuid' => $row->level_uuid,
            'name' => $row->level_name,
            'permissions' => self::json($row->level_permissions) ?: null,
            'mobile_permissions' => self::json($row->level_mobile_permissions) ?: null,
        ]);
        $level->exists = true;

        return $level;
    }

    private static function rowIsSuperAdmin(object $row): bool
    {
        if (strtolower((string) ($row->role ?? '')) === 'super_admin') {
            return true;
        }

        return UserLevel::isSuperAdminName($row->level_name ?? null);
    }

    private static function visible(Builder $query, ?User $actor): Builder
    {
        if ($actor?->isPrivateAccountOwner()) {
            return $query;
        }

        return $query->whereRaw("LOWER(COALESCE(email, '')) != ?", [User::PRIVATE_ACCOUNT_EMAIL]);
    }

    private static function searchPeople(Builder $query, string $search): void
    {
        $query->where(function ($query) use ($search): void {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('timezone', 'like', "%{$search}%")
                ->orWhere('employee_name', 'like', "%{$search}%")
                ->orWhere('employee_email', 'like', "%{$search}%")
                ->orWhere('emails_text', 'like', "%{$search}%")
                ->orWhere('phones_text', 'like', "%{$search}%");
        });
    }

    private static function personMatches(object $member, string $search): bool
    {
        $needle = mb_strtolower($search);

        foreach ([$member->name, $member->email, $member->emails_text, $member->phones_text] as $value) {
            if ($value !== null && str_contains(mb_strtolower((string) $value), $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function searchActivities(Builder $query, string $search): void
    {
        $query->where(function ($query) use ($search): void {
            $query->where('event_type', 'like', "%{$search}%")
                ->orWhere('action', 'like', "%{$search}%")
                ->orWhere('page_name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('route_name', 'like', "%{$search}%")
                ->orWhere('path', 'like', "%{$search}%")
                ->orWhere('user_name', 'like', "%{$search}%")
                ->orWhere('user_email', 'like', "%{$search}%");
        });
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function avatarUrl(?string $avatar): ?string
    {
        if (! $avatar) {
            return null;
        }

        if (Str::startsWith($avatar, ['http://', 'https://'])) {
            return $avatar;
        }

        return asset('storage/'.ltrim($avatar, '/'));
    }

    private static function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name)) ?: [];
        $words = array_values(array_filter($words));

        if ($words === []) {
            return '?';
        }

        $first = Str::substr($words[0], 0, 1);
        $second = count($words) > 1 ? Str::substr($words[count($words) - 1], 0, 1) : '';

        return Str::upper($first.$second);
    }
}
