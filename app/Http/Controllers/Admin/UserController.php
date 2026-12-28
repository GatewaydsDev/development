<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientCompany;
use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Models\Language;
use App\Models\LoginBlockLog;
use App\Models\MicrosoftAccount;
use App\Models\Profession;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserEmail;
use App\Models\UserLevel;
use App\Models\UserPhone;
use App\Support\ClientCompanyTeam;
use App\Support\ClientPortalAccess;
use App\Support\DirectoryClientCompany;
use App\Support\LoginLockout;
use App\Support\MicrosoftAccountCatalog;
use App\Support\MicrosoftAccountLookup;
use App\Support\MicrosoftConnectionTest;
use App\Support\PermissionRealtime;
use App\Support\RegistrationApproval;
use App\Support\SessionControl;
use App\Support\UserContacts;
use App\Support\UserDefaults;
use App\Support\UserEmployeeLink;
use App\Support\UserLevelAccess;
use App\Support\UserLevelCatalog;
use App\Support\UserMemberships;
use App\Support\UserProcedure;
use App\Support\UserScopeGuard;
use App\Support\UserTimezones;
use App\Support\UserViews;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    private const DIRECTORY_PREFIX = 'directory:';

    /** @return array<string, mixed> */
    private function blockLogPayload(LoginBlockLog $log): array
    {
        return [
            'id' => $log->id,
            'user_id' => $log->user_id,
            'name' => $log->name,
            'email' => $log->email,
            'kind' => $log->kind,
            'source' => $log->source,
            'blocked_by' => $log->blocked_by,
            'reason' => $log->reason,
            'release_reason' => $log->release_reason,
            'attempts' => $log->attempts,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'emails_sent' => $log->emails_sent,
            'blocked_at' => $log->blocked_at?->toIso8601String(),
            'released_at' => $log->released_at?->toIso8601String(),
            'released_by' => $log->released_by,
            'release_method' => $log->release_method,
        ];
    }

    public function index(Request $request): Response
    {
        if ($fromView = UserViews::managementIndex($request)) {
            return Inertia::render('Admin/Users/Index', $fromView);
        }

        $search = (string) $request->query('search', '');
        $canSeeHistory = (bool) $request->user()?->can('update-users');
        $blockHistory = $canSeeHistory
            ? LoginBlockLog::query()->latest('blocked_at')->get()->groupBy('user_id')
            : collect();

        $canReviewRegistrations = (bool) $request->user()?->hasPermission('review-registrations');
        $canArchiveUsers = (bool) $request->user()?->hasPermission('archive-users');
        $recentLogs = $canSeeHistory ? LoginBlockLog::query()->latest('blocked_at')->limit(25)->get() : collect();
        $logUsers = User::query()->whereIn('id', $recentLogs->pluck('user_id')->filter())->get()->keyBy('id');

        $companyNames = DB::table('client_company_users')
            ->join('client_companies', 'client_companies.id', '=', 'client_company_users.client_company_id')
            ->pluck('client_companies.name', 'client_company_users.user_id');

        $row = fn (User $user): array => [
            'company_name' => $this->userIsSuperAdmin($user)
                ? $this->superAdminCompany()['name']
                : ($companyNames->get($user->id) ?: $user->company_name),
            'id' => $user->id,
            'uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'job_title' => $user->job_title,
            ...$this->timezoneFields($user->timezone),
            'employee' => $user->employee ? [
                'uuid' => $user->employee->uuid,
                'name' => $user->employee->fullName(),
                'job_title' => $user->employee->job_title,
                'status' => $user->employee->employment_status,
                'status_label' => Employee::statusLabel($user->employee->employment_status),
            ] : null,
            'microsoft_mailbox' => $request->user()?->managesMicrosoft365()
                ? $user->microsoft_mailbox
                : null,
            'microsoft_app_ready' => $request->user()?->managesMicrosoft365()
                && $this->userIsSuperAdmin($user)
                && filled($user->microsoft_client_secret),
            'primary_email' => $user->emails->first()?->email,
            'primary_phone' => ($phone = $user->phones->first())
                ? trim((UserContacts::COUNTRIES[$phone->country]['name'] ?? '').' '.$phone->phone)
                : null,
            'avatar_url' => $user->avatar_url,
            'initials' => $user->initials,
            'date_of_birth' => $user->date_of_birth?->format('m/d/Y'),
            'preferred_language' => $user->preferredLanguage
                ? [
                    'id' => $user->preferredLanguage->id,
                    'name' => $user->preferredLanguage->name,
                    'abbreviation' => $user->preferredLanguage->abbreviation,
                ]
                : null,
            'level' => $user->level
                ? [
                    'id' => $user->level->id,
                    'uuid' => $user->level->uuid,
                    'name' => $user->level->name,
                ]
                : null,
            'status' => $user->account_status,
            'can_change_status' => $this->canChangeStatus($request->user(), $user),
            'can_archive' => ! $user->trashed() && $this->canArchive($request->user(), $user),
            'archived' => $user->trashed(),
            'block_history' => $canSeeHistory
                ? ($blockHistory->get($user->id) ?? collect())->map(fn (LoginBlockLog $log): array => $this->blockLogPayload($log))->values()->all()
                : [],
            'created_at' => $user->created_at?->format('m/d/Y'),
            'last_login_at' => $user->last_login_at?->format('m/d/Y g:i A'),
            'last_login_device' => $user->last_login_device,
            'activity' => $request->user()?->hasPermission('view-user-activity')
                ? $this->recentActivity($user)
                : null,
        ];

        return Inertia::render('Admin/Users/Index', [
            'registrationRequests' => $canReviewRegistrations
                ? RegistrationRequest::query()
                    ->where('status', '!=', RegistrationRequest::COMPLETED)
                    ->orderByRaw("status = 'pending' desc")
                    ->latest()
                    ->limit(50)
                    ->get()
                    ->map(fn (RegistrationRequest $registration): array => [
                        'id' => $registration->id,
                        'name' => $registration->name,
                        'email' => $registration->email,
                        'status' => $registration->isExpired() ? RegistrationRequest::EXPIRED : $registration->status,
                        'level' => $registration->role ? RegistrationApproval::levelLabel($registration->role) : null,
                        'role' => $registration->role,
                        'ip_address' => $registration->ip_address,
                        'requested_at' => $registration->created_at?->format('m/d/Y g:i A'),
                        'approve_url' => route('register.approve', $registration),
                        'deny_url' => route('register.deny', $registration),
                        'reopen_url' => route('register.reopen', $registration),
                    ])->all()
                : [],
            'registrationLevels' => $canReviewRegistrations ? RegistrationApproval::levelOptions() : [],
            'blockLogs' => $recentLogs->map(function (LoginBlockLog $log) use ($request, $logUsers): array {
                $target = $logUsers->get($log->user_id);

                return $this->blockLogPayload($log) + [
                    'user_status' => $target?->account_status,
                    'can_change_status' => $target !== null && $this->canChangeStatus($request->user(), $target),
                ];
            })->all(),
            'canArchiveUsers' => $canArchiveUsers,
            'filters' => [
                'search' => $search,
                'archived' => $canArchiveUsers && $request->boolean('archived'),
            ],
            'clientGroups' => $request->boolean('archived') ? [] : $this->clientGroups($request, $search, $row),
            'canManageMicrosoft' => (bool) $request->user()?->managesMicrosoft365(),
            'statistics' => $this->directoryStats($request->user()),
            'users' => User::query()
                ->visibleTo($request->user())
                ->when($canArchiveUsers && $request->boolean('archived'), fn ($query) => $query->onlyTrashed())
                ->whereNotIn('id', DB::table('client_company_users')->select('user_id'))
                ->with([
                    'level:id,uuid,name',
                    'preferredLanguage:id,name,abbreviation',
                    'emails' => fn ($query) => $query->where('is_primary', true),
                    'phones' => fn ($query) => $query->where('is_primary', true),
                    'employee:id,uuid,first_name,last_name,job_title,employment_status,email',
                ])
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('company_name', 'like', "%{$search}%")
                            ->orWhere('timezone', 'like', "%{$search}%")
                            ->orWhereHas('employee', function ($employee) use ($search): void {
                                $employee->where('first_name', 'like', "%{$search}%")
                                    ->orWhere('last_name', 'like', "%{$search}%")
                                    ->orWhere('email', 'like', "%{$search}%");
                            })
                            ->orWhereHas('emails', fn ($emails) => $emails->where('email', 'like', "%{$search}%"))
                            ->orWhereHas('phones', fn ($phones) => $phones->where('phone', 'like', "%{$search}%"));
                    });
                })
                ->latest()
                ->paginate($this->usersPerPage($request))
                ->withQueryString()
                ->through($row),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Users/Create', [
            'levels' => $this->levels(),
            'languages' => $this->languages(),
            'accessPermissions' => UserLevelAccess::catalog(),
            'canCreateUserLevel' => (bool) $request->user()?->hasPermission('manage-access'),
            'canManageClientUsers' => (bool) $request->user()?->canManageClientUsers(),
            'canManageIndividualPermissions' => (bool) $request->user()?->canManageClientUsers(),
            'canAssignMailbox' => (bool) $request->user()?->managesMicrosoft365(),
            'microsoftUsernames' => $this->microsoftUsernames($request),
            'superAdminLevelNames' => UserLevel::SUPER_ADMIN_ALIASES,
            'positions' => $this->positions(),
            'timezones' => UserTimezones::choices(),
            'userDefaults' => $this->userDefaults($request),
            'clientCompanies' => $this->clientCompanies(),
            'companies' => $this->companyChoices(),
            'parentCompany' => $this->parentCompany(),
            'employees' => $this->employeeChoices(),
            'additionalLevelIds' => [],
        ]);
    }

    /**
     * @return list<string>
     */
    private function microsoftUsernames(Request $request): array
    {
        return $request->user()?->managesMicrosoft365()
            ? MicrosoftAccountLookup::usernames()
            : [];
    }

    /**
     * @return array{password: ?string, level_id: ?int, language_id: ?int, can_manage: bool}
     */
    private function userDefaults(Request $request): array
    {
        return [...(UserViews::defaultChoices() ?? UserDefaults::all()), 'can_manage' => (bool) $request->user()?->can('manage-access')];
    }

    /** @return list<array{uuid: string, name: string}> */
    /** @return array<int, array<string, mixed>> */
    private function clientGroups(Request $request, string $search, Closure $row): array
    {
        return ClientCompany::query()
            ->with(['users' => fn ($query) => $query
                ->visibleTo($request->user())
                ->with([
                    'level:id,uuid,name',
                    'preferredLanguage:id,name,abbreviation',
                    'emails' => fn ($emails) => $emails->where('is_primary', true),
                    'phones' => fn ($phones) => $phones->where('is_primary', true),
                ])])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhereHas('users', fn ($users) => $users->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.email', 'like', "%{$search}%"));
            }))
            ->orderBy('name')
            ->get()
            ->filter(fn (ClientCompany $company): bool => $company->users->isNotEmpty())
            ->map(fn (ClientCompany $company): array => [
                'uuid' => $company->uuid,
                'name' => $company->name,
                'members' => $company->users
                    ->sortByDesc(fn (User $member): int => (int) $member->pivot->is_master)
                    ->map(fn (User $member): array => $row($member) + [
                        'client_role' => $member->pivot->is_master
                            ? 'master'
                            : (UserLevel::managesClientTeam($member->level?->name) ? 'manager' : 'viewer'),
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    private function clientCompanies(): array
    {
        $clients = ClientCompany::query()
            ->when(
                Schema::hasColumn('client_companies', 'portal_enabled'),
                fn ($query) => $query->where(function ($query): void {
                    $query->where('portal_enabled', true)->orWhereNull('portal_enabled');
                }),
            )
            ->when(
                Schema::hasColumn('client_companies', 'company_type'),
                fn ($query) => $query->where(function ($query): void {
                    $query->where('company_type', 'client')->orWhereNull('company_type');
                }),
            )
            ->when(
                Schema::hasColumn('client_companies', 'is_client'),
                fn ($query) => $query->where(function ($query): void {
                    $query->where('is_client', true)->orWhereNull('is_client');
                }),
            )
            ->get(['id', 'uuid', 'name', 'contact_company_id']);
        $linked = $clients->pluck('contact_company_id')->filter();

        $directory = ContactCompany::query()
            ->where('is_active', true)
            ->whereNotIn('id', $linked)
            ->get()
            ->filter(fn (ContactCompany $company): bool => DirectoryClientCompany::directoryCompanyIsSelectable($company));

        return $clients
            ->filter(function (ClientCompany $company): bool {
                if (! $company->contact_company_id) {
                    return $company->isClient();
                }

                $directory = ContactCompany::query()->find($company->contact_company_id);

                return $directory
                    ? DirectoryClientCompany::directoryCompanyIsSelectable($directory)
                    : $company->isClient();
            })
            ->map(fn (ClientCompany $company): array => [
                'uuid' => $company->uuid,
                'name' => $company->name,
                'projects' => $company->linkedProjects()->orderBy('name')->get(['uuid', 'name'])
                    ->map(fn ($project): array => ['uuid' => $project->uuid, 'name' => $project->name])
                    ->all(),
            ])
            ->concat($directory->map(fn (ContactCompany $company): array => [
                'uuid' => self::DIRECTORY_PREFIX.$company->uuid,
                'name' => $company->name,
                'projects' => [],
            ]))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, name: string, company_type: string}|null
     */
    private function parentCompany(): ?array
    {
        $fallbackName = $this->superAdminCompanyName();

        if (Schema::hasTable('companies')) {
            $company = Company::query()->orderByDesc('id')->first();

            if ($company) {
                $contact = ContactCompany::query()->firstOrCreate(
                    ['name' => $company->legal_name ?: $company->name],
                    [
                        'company_type' => 'parent',
                        'is_client' => false,
                        'client_portal_enabled' => false,
                        'is_active' => true,
                    ],
                );

                return [
                    'id' => $company->id,
                    'name' => $company->legal_name ?: $company->name,
                    'company_type' => $company->company_type ?: 'parent',
                    'contact_company_id' => $contact->id,
                ];
            }
        }

        if (! Schema::hasTable('contact_companies')) {
            return null;
        }

        $contact = $this->superAdminContactCompany();

        return [
            'id' => $contact->id,
            'name' => $fallbackName,
            'company_type' => 'parent',
            'contact_company_id' => $contact->id,
        ];
    }

    private function superAdminCompanyName(): string
    {
        return 'Gateway Door Systems';
    }

    /**
     * @return array{id: int, name: string}
     */
    private function superAdminCompany(): array
    {
        $company = $this->superAdminContactCompany();

        return [
            'id' => $company->id,
            'name' => $this->superAdminCompanyName(),
        ];
    }

    private function superAdminContactCompany(): ContactCompany
    {
        return ContactCompany::query()->firstOrCreate(
            ['name' => $this->superAdminCompanyName()],
            [
                'company_type' => 'parent',
                'is_client' => false,
                'client_portal_enabled' => false,
                'is_active' => true,
            ],
        );
    }

    /**
     * Employees free to connect, plus the employee already connected to this user.
     *
     * @return list<array{uuid: string, name: string, email: string|null, job_title: string|null, department: string|null, status: string|null, status_label: string}>
     */
    private function employeeChoices(?User $user = null): array
    {
        return Employee::query()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'uuid', 'first_name', 'last_name', 'email', 'job_title', 'department', 'employment_status', 'contact_company_id', 'user_id'])
            ->map(fn (Employee $employee): array => [
                'uuid' => $employee->uuid,
                'name' => $employee->fullName(),
                'email' => $employee->email,
                'job_title' => $employee->job_title,
                'department' => $employee->department,
                'status' => $employee->employment_status,
                'status_label' => Employee::statusLabel($employee->employment_status),
                'contact_company_id' => $employee->contact_company_id,
                'user_id' => $employee->user_id,
            ])
            ->all();
    }

    /** @return array<string, mixed>|null */
    private function clientCompanyPayload(User $user): ?array
    {
        $company = ClientPortalAccess::company($user);

        if (! $company) {
            return null;
        }

        return [
            'uuid' => $company->uuid,
            'name' => $company->name,
            'is_master' => (bool) $company->pivot->is_master,
            'members' => $company->users()
                ->orderByDesc('client_company_users.is_master')
                ->orderBy('name')
                ->get()
                ->map(fn (User $member): array => [
                    'uuid' => $member->uuid,
                    'name' => $member->name,
                    'email' => $member->email,
                    'role' => $member->pivot->is_master
                        ? 'master'
                        : ($member->hasPermission('manage-client-team') ? 'manager' : 'viewer'),
                    'last_login_at' => $member->last_login_at?->toDateTimeString(),
                    'is_current' => $member->is($user),
                ])
                ->all(),
        ];
    }

    private function prepareEmployeeLink(Request $request): void
    {
        foreach (['employee_uuid', 'employee_id'] as $field) {
            if ($request->exists($field) && blank($request->input($field))) {
                $request->merge([$field => null]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function clientCompanyRules(?int $userId = null): array
    {
        return [
            'client_company_uuid' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $exists = str_starts_with($value, self::DIRECTORY_PREFIX)
                    ? (($directory = ContactCompany::where('uuid', substr($value, strlen(self::DIRECTORY_PREFIX)))->first())
                        && DirectoryClientCompany::directoryCompanyIsSelectable($directory))
                    : ClientCompany::where('uuid', $value)->exists();

                if (! $exists) {
                    $fail('The selected company is invalid.');
                }
            }],
            'client_company_name' => ['nullable', 'string', 'max:255'],
            'client_company_master' => ['sometimes', 'boolean'],
            'client_all_projects' => ['sometimes', 'boolean'],
            'client_project_uuids' => ['sometimes', 'array'],
            'client_project_uuids.*' => ['uuid'],
            'can_view_progress' => ['sometimes', 'boolean'],
            'can_view_photos' => ['sometimes', 'boolean'],
            'can_view_videos' => ['sometimes', 'boolean'],
            'permission_overrides' => ['sometimes', 'array'],
            'permission_overrides.*' => ['nullable', 'boolean'],
            'mobile_permission_overrides' => ['sometimes', 'array'],
            'mobile_permission_overrides.*' => ['nullable', 'boolean'],
            'user_scope' => ['nullable', 'in:system,internal,client'],
            'employee_uuid' => ['nullable', 'string', Rule::exists('employees', 'uuid')],
            'employee_id' => [
                'nullable',
                'integer',
                Rule::exists('employees', 'id'),
                Rule::unique('users', 'employee_id')->ignore($userId),
            ],
            'sync_from_employee' => ['sometimes', 'boolean'],
        ];
    }

    private function isClientLevel(UserLevel $level): bool
    {
        return $level->isClientLevel();
    }

    /** @param array<string, mixed> $validated */
    private function assertClientCompany(UserLevel $level, array $validated): void
    {
        if ($this->isClientLevel($level)
            && blank($validated['client_company_uuid'] ?? null)
            && blank($validated['client_company_name'] ?? null)) {
            throw ValidationException::withMessages([
                'client_company_uuid' => 'Choose a company marked as Client.',
            ]);
        }
    }

    /** @param array<string, mixed> $validated */
    private function assertLevelScope(UserLevel $level, array $validated): void
    {
        $clientCompany = filled($validated['client_company_uuid'] ?? null) || filled($validated['client_company_name'] ?? null);
        UserMemberships::assertLevelAllowed($level, $clientCompany || $this->isClientLevel($level));

        if ($this->requestedEmployee($validated) && ($level->isClientLevel() || $level->resolvedScope() === UserLevel::SCOPE_CLIENT)) {
            throw ValidationException::withMessages([
                'level_id' => 'Employee access can use an internal or system level only.',
            ]);
        }

        if ($level->isSuperAdminLevel() || $level->resolvedScope() === UserLevel::SCOPE_INTERNAL) {
            $validated['additional_level_ids'] = [];
        }

        foreach ($validated['additional_level_ids'] ?? [] as $levelId) {
            $extra = UserLevel::query()->find((int) $levelId);
            if (! $extra) {
                continue;
            }

            UserMemberships::assertStaffLevel($extra);

            if ($level->isClientLevel() || $extra->isClientLevel()) {
                throw ValidationException::withMessages([
                    'additional_level_ids' => 'A client user can keep client levels only.',
                ]);
            }

            $primary = $level->resolvedScope();
            $extraScope = $extra->resolvedScope();
            $compatible = $primary === $extraScope
                || ($primary === UserLevel::SCOPE_SYSTEM && $extraScope === UserLevel::SCOPE_INTERNAL)
                || ($primary === UserLevel::SCOPE_INTERNAL && $extraScope === UserLevel::SCOPE_SYSTEM);

            if (! $compatible) {
                throw ValidationException::withMessages([
                    'additional_level_ids' => 'Additional levels must stay in a compatible scope.',
                ]);
            }
        }

        UserScopeGuard::assert($level, $validated);
        UserScopeGuard::assertAdditionalLevels($level, $validated);
    }

    /**
     * @return array<string, mixed>
     */
    private function clientAccessFields(User $user): array
    {
        $user->loadMissing('level');
        $company = ClientPortalAccess::company($user);
        $pivot = $company?->pivot;
        $projectUuids = $user->clientProjects()->pluck('uuid')->all();

        return [
            'user_scope' => $user->level?->resolvedScope() ?? UserLevel::SCOPE_SYSTEM,
            'client_all_projects' => $pivot ? (bool) $pivot->all_projects : true,
            'client_project_uuids' => $projectUuids,
            'can_view_progress' => $pivot ? (bool) ($pivot->can_view_progress ?? true) : true,
            'can_view_photos' => $pivot ? (bool) ($pivot->can_view_photos ?? true) : true,
            'can_view_videos' => $pivot ? (bool) ($pivot->can_view_videos ?? true) : true,
        ];
    }

    private function defaultParentCompanyName(UserLevel $level, ?string $companyName): ?string
    {
        if ($level->isSuperAdminLevel()) {
            return $this->superAdminCompanyName();
        }

        if ($level->resolvedScope() !== UserLevel::SCOPE_SYSTEM || filled($companyName)) {
            return $companyName;
        }

        return $this->parentCompany()['name'] ?? $companyName;
    }

    private function canonicalAssignableLevel(UserLevel $level): UserLevel
    {
        $mapped = UserLevelCatalog::aliases()[$level->name] ?? null;

        if (! $mapped) {
            return $level;
        }

        return UserLevel::query()->where('name', $mapped)->first() ?? $level;
    }

    private function ensureSystemCompanyId(UserLevel $level, mixed $companyId): mixed
    {
        if ($level->isSuperAdminLevel()) {
            return $this->superAdminCompany()['id'];
        }

        if ($level->resolvedScope() !== UserLevel::SCOPE_SYSTEM || filled($companyId)) {
            return $companyId;
        }

        $parent = $this->parentCompany();

        if (! $parent) {
            return $companyId;
        }

        $company = ContactCompany::query()->firstOrCreate(
            ['name' => $parent['name']],
            [
                'company_type' => 'parent',
                'is_client' => false,
                'client_portal_enabled' => false,
                'is_active' => true,
            ],
        );

        return $company->id;
    }

    /** @param array<string, mixed> $validated */
    private function assertEmployeeLink(?User $user, array $validated): void
    {
        $employee = $this->requestedEmployee($validated);

        if ($employee === null) {
            return;
        }

        $companyId = $validated['company_id'] ?? null;

        if (filled($companyId) && $employee->contact_company_id && (int) $employee->contact_company_id !== (int) $companyId) {
            throw ValidationException::withMessages([
                'employee_uuid' => 'Choose an employee who belongs to the selected company.',
            ]);
        }

        if ($user === null) {
            $taken = User::query()->where('employee_id', $employee->id)->exists()
                || ($employee->user_id !== null);

            if ($taken) {
                throw ValidationException::withMessages([
                    'employee_uuid' => 'This employee is already connected to another user.',
                ]);
            }

            return;
        }

        UserEmployeeLink::assertAvailable($user, $employee);
    }

    /** @param array<string, mixed> $validated */
    private function requestedEmployee(array $validated): ?Employee
    {
        $uuid = $validated['employee_uuid'] ?? null;
        $id = $validated['employee_id'] ?? null;

        if (blank($uuid) && blank($id)) {
            return null;
        }

        $employee = filled($uuid)
            ? Employee::query()->where('uuid', $uuid)->first()
            : Employee::query()->find($id);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_uuid' => 'Choose a valid employee.',
            ]);
        }

        if (filled($id) && (int) $employee->id !== (int) $id) {
            throw ValidationException::withMessages([
                'employee_id' => 'The selected employee does not match that employee record.',
            ]);
        }

        return $employee;
    }

    /** @param array<string, mixed> $validated */
    private function syncEmployeeLink(Request $request, User $user, array $validated): void
    {
        if (! array_key_exists('employee_uuid', $validated) && ! array_key_exists('employee_id', $validated)) {
            return;
        }

        $employee = $this->requestedEmployee($validated);

        if ($request->boolean('sync_from_employee') && $employee !== null) {
            UserEmployeeLink::fillEmptySignature($user, $employee);
            $user->save();
        }

        UserEmployeeLink::sync($user, $employee, $request);
    }

    /** @param array<string, mixed> $validated */
    private function syncClientCompany(Request $request, User $user, UserLevel $level, array $validated): void
    {
        if (! $this->isClientLevel($level)) {
            ClientCompanyTeam::place(null, $user, false, $request->user());

            return;
        }

        $uuid = $validated['client_company_uuid'] ?? null;

        if (blank($uuid)) {
            $company = ClientCompany::create(['name' => trim($validated['client_company_name'])]);
        } elseif (str_starts_with($uuid, self::DIRECTORY_PREFIX)) {
            $directory = ContactCompany::where('uuid', substr($uuid, strlen(self::DIRECTORY_PREFIX)))->firstOrFail();

            if (! DirectoryClientCompany::directoryCompanyIsSelectable($directory)) {
                throw ValidationException::withMessages([
                    'client_company_uuid' => 'Choose a company marked as Client.',
                ]);
            }

            $company = DirectoryClientCompany::sync($directory) ?? ClientCompany::firstOrCreate(
                ['contact_company_id' => $directory->id],
                ['name' => $directory->name],
            );
        } else {
            $company = ClientCompany::where('uuid', $uuid)->firstOrFail();
        }

        if (! $company->portalEnabled()) {
            throw ValidationException::withMessages([
                'client_company_uuid' => 'Choose a client company with portal access enabled.',
            ]);
        }

        ClientCompanyTeam::place(
            $company,
            $user,
            UserLevel::managesClientTeam($level->name) && (bool) ($validated['client_company_master'] ?? false),
            $request->user(),
            [
                'all_projects' => (bool) ($validated['client_all_projects'] ?? true),
                'project_uuids' => $validated['client_project_uuids'] ?? [],
                'can_view_progress' => $level->hasPermission('view-client-job-progress'),
                'can_view_photos' => $level->hasPermission('view-project-photos'),
                'can_view_videos' => $level->hasPermission('view-project-videos'),
            ],
        );
    }

    public function emailAvailability(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('create-users') || $request->user()?->can('update-users'),
            403,
        );

        $validated = $request->validate([
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ]);

        $email = strtolower(trim((string) ($validated['email'] ?? '')));

        if ($email === '') {
            return response()->json(['available' => true]);
        }

        $exists = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->when(
                $validated['user_id'] ?? null,
                fn ($query, int $userId) => $query->whereKeyNot($userId),
            )
            ->exists();

        return response()->json([
            'available' => ! $exists,
        ]);
    }

    public function microsoftCredentials(Request $request): JsonResponse
    {
        abort_unless($request->user()?->managesMicrosoft365(), 403);

        $validated = $request->validate([
            'username' => ['required', 'string', 'email', 'max:255'],
        ]);

        $credentials = MicrosoftAccountLookup::credentials($validated['username']);

        if ($credentials === null) {
            return response()->json([
                'found' => false,
            ]);
        }

        return response()->json([
            'found' => true,
            ...$credentials,
        ]);
    }

    public function testMicrosoftConnection(Request $request): JsonResponse
    {
        abort_unless($request->user()?->managesMicrosoft365(), 403);

        $validated = $request->validate([
            'username' => ['nullable', 'string', 'email', 'max:255'],
            'mailbox' => ['nullable', 'string', 'email', 'max:255'],
            'tenant_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ]);

        $username = strtolower(trim((string) ($validated['username'] ?? $validated['mailbox'] ?? '')));
        $found = $username !== '' ? MicrosoftAccountLookup::credentials($username) : null;
        $secret = trim((string) ($validated['client_secret'] ?? ''));

        if ($secret === '') {
            $secret = MicrosoftAccountLookup::savedSecret(
                isset($validated['user_id']) ? (int) $validated['user_id'] : null,
                $username,
            );
        }

        $result = MicrosoftConnectionTest::run(
            trim((string) ($validated['tenant_id'] ?? $found['tenant_id'] ?? config('services.microsoft.tenant_id'))),
            trim((string) ($validated['client_id'] ?? $found['client_id'] ?? config('services.microsoft.client_id'))),
            $secret,
            trim((string) ($validated['mailbox'] ?? $found['mailbox'] ?? $username)),
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->prepareMailbox($request);
        $this->prepareMicrosoftCredentials($request);
        $this->prepareCompany($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['nullable', 'integer', Rule::exists(ContactCompany::class, 'id')->whereNull('deleted_at')],
            'company_name' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'date_of_birth' => ['nullable', 'date_format:m/d/Y'],
            'timezone' => ['nullable', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'language_id' => ['nullable', 'integer', Rule::exists(Language::class, 'id')],
            'level_id' => ['required', 'integer', Rule::exists(UserLevel::class, 'id')],
            'additional_level_ids' => ['sometimes', 'array'],
            'additional_level_ids.*' => ['integer', Rule::exists(UserLevel::class, 'id')],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            ...$this->clientCompanyRules(),
            ...UserContacts::rules(),
            ...$this->mailboxRules($request),
            ...$this->microsoftCredentialRules($request),
        ]);

        [$emails, $phones] = UserContacts::prepare(
            $validated['emails'] ?? [],
            $validated['phones'] ?? [],
            null,
        );

        $level = $this->canonicalAssignableLevel(UserLevel::findOrFail($validated['level_id']));
        $validated['level_id'] = $level->id;
        $this->assertActorCanAssignLevel($request->user(), $level);
        $this->assertClientCompany($level, $validated);
        $this->assertLevelScope($level, $validated);

        if ($level->isSuperAdminLevel()) {
            $company = $this->superAdminCompany();
            $validated['company_id'] = $company['id'];
            $validated['company_name'] = $company['name'];
            $validated['employee_uuid'] = '';
            $validated['employee_id'] = null;
        } elseif ($level->resolvedScope() === UserLevel::SCOPE_INTERNAL) {
            $validated['company_id'] = null;
            $validated['company_name'] = null;
            $validated['employee_uuid'] = '';
            $validated['employee_id'] = null;
        }

        $validated['company_id'] = $this->ensureSystemCompanyId($level, $validated['company_id'] ?? null);
        $this->assertEmployeeLink(null, $validated);
        [$companyId, $companyName] = $this->linkedCompany($validated['company_id'] ?? null, $validated['company_name'] ?? null);
        $companyName = $this->defaultParentCompanyName($level, $companyName);

        DB::transaction(function () use ($request, $validated, $level, $emails, $phones, $companyId, $companyName): void {
            $avatar = $request->hasFile('avatar')
                ? $request->file('avatar')->store('avatars', 'public')
                : null;

            if (UserProcedure::available()) {
                $userId = UserProcedure::call(
                    UserProcedure::INSERT,
                    null,
                    $this->userProcedurePayload($request, $validated, $level, $emails, $phones, $companyId, $companyName, $avatar, Hash::make($validated['password'])),
                );
                $user = User::query()->findOrFail($userId);
                if ($request->user()?->managesMicrosoft365()) {
                    MicrosoftAccountCatalog::applyToUser($user);
                }
            } else {
                $user = User::create([
                    'name' => $validated['name'],
                    'company_name' => $companyName,
                    'contact_company_id' => $companyId,
                    'job_title' => $this->position($validated['job_title'] ?? null),
                    'email' => $validated['email'],
                    'avatar' => $avatar,
                    'date_of_birth' => $this->dateOfBirth($validated['date_of_birth'] ?? null),
                    'timezone' => UserTimezones::normalize($validated['timezone'] ?? null),
                    'language_id' => $validated['language_id'] ?? null,
                    'level_id' => $level->id,
                    'role' => str($level->name)->lower()->replace(' ', '_')->toString(),
                    'password' => Hash::make($validated['password']),
                ]);

                UserContacts::sync($user, $emails, $phones);
                $this->assignMailbox($request, $user, $validated);
                $this->assignMicrosoftCredentials($request, $user, $validated, $level);
                UserMemberships::syncAdditional($user, $level->isSuperAdminLevel() || $level->resolvedScope() === UserLevel::SCOPE_INTERNAL ? [] : ($validated['additional_level_ids'] ?? []));
            }

            $this->rememberPosition($user->job_title);
            $this->syncClientCompany($request, $user, $level, $validated);
            $this->syncEmployeeLink($request, $user, $validated);
            $this->syncClientPermissionOverrides($request, $user->fresh() ?? $user, $level, $validated);
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'User created successfully.');
    }

    public function edit(User $user): Response
    {
        abort_unless(request()->user()?->canViewUserAccount($user), 404);
        $this->assertActorCanManageClientUser(request()->user(), $user);

        if ($fromView = UserViews::editForm($user->id, request()->user())) {
            $canManageMicrosoft = (bool) request()->user()?->managesMicrosoft365();
            $company = $this->companyFields($user);
            $user->load('emails');

            return Inertia::render('Admin/Users/Edit', [
                'userDefaults' => $this->userDefaults(request()),
                'levels' => $this->levels(),
                'languages' => $this->languages(),
                'accessPermissions' => UserLevelAccess::catalog(),
                'canCreateUserLevel' => (bool) request()->user()?->hasPermission('manage-access'),
                'canManageClientUsers' => (bool) request()->user()?->canManageClientUsers(),
                'canManageIndividualPermissions' => $this->canOverrideUserPermissions(request()->user(), $user),
                'canAssignMailbox' => $canManageMicrosoft,
                'microsoftUsernames' => $this->microsoftUsernames(request()),
                'positions' => $this->positions(),
                'timezones' => UserTimezones::choices(),
                'superAdminLevelNames' => UserLevel::SUPER_ADMIN_ALIASES,
                'clientCompanies' => $this->clientCompanies(),
                'companies' => $this->companyChoices($company['company_id']),
                'parentCompany' => $this->parentCompany(),
                'employees' => $this->employeeChoices($user),
                'additionalLevelIds' => $this->additionalLevelIds($user),
                'clientCompany' => $fromView['clientCompany'],
                'managedUser' => [
                    ...$fromView['managedUser'],
                    ...$company,
                    ...$this->clientAccessFields($user),
                    'emails' => $this->contactEmailPayload($user),
                ],
            ]);
        }

        $user->load(['level:id,uuid,name', 'preferredLanguage:id,name,abbreviation', 'emails', 'phones']);
        $canManageMicrosoft = (bool) request()->user()?->managesMicrosoft365();
        $company = $this->companyFields($user);

        return Inertia::render('Admin/Users/Edit', [
            'userDefaults' => $this->userDefaults(request()),
            'levels' => $this->levels(),
            'languages' => $this->languages(),
            'accessPermissions' => UserLevelAccess::catalog(),
            'canCreateUserLevel' => (bool) request()->user()?->hasPermission('manage-access'),
            'canManageClientUsers' => (bool) request()->user()?->canManageClientUsers(),
            'canManageIndividualPermissions' => $this->canOverrideUserPermissions(request()->user(), $user),
            'canAssignMailbox' => $canManageMicrosoft,
            'microsoftUsernames' => $this->microsoftUsernames(request()),
            'positions' => $this->positions(),
            'timezones' => UserTimezones::choices(),
            'superAdminLevelNames' => UserLevel::SUPER_ADMIN_ALIASES,
            'clientCompanies' => $this->clientCompanies(),
            'companies' => $this->companyChoices($company['company_id']),
            'parentCompany' => $this->parentCompany(),
            'employees' => $this->employeeChoices($user),
            'additionalLevelIds' => $this->additionalLevelIds($user),
            'clientCompany' => $this->clientCompanyPayload($user),
            'managedUser' => [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'name' => $user->name,
                'company_id' => $company['company_id'],
                'company_name' => $company['company_name'],
                'job_title' => $user->job_title,
                'email' => $user->email,
                'microsoft_mailbox' => $canManageMicrosoft
                    ? $user->microsoft_mailbox
                    : null,
                'microsoft_tenant_id' => $canManageMicrosoft
                    ? $user->microsoft_tenant_id
                    : null,
                'microsoft_client_id' => $canManageMicrosoft
                    ? $user->microsoft_client_id
                    : null,
                'microsoft_client_secret_id' => $canManageMicrosoft
                    ? $user->microsoft_client_secret_id
                    : null,
                'microsoft_client_secret_saved' => $canManageMicrosoft
                    && filled($user->microsoft_client_secret),
                'avatar_url' => $user->avatar_url,
                'initials' => $user->initials,
                'date_of_birth' => $user->date_of_birth?->format('m/d/Y'),
                'timezone' => $user->timezone,
                'employee_uuid' => $user->employee?->uuid,
                'language_id' => $user->language_id,
                'preferred_language' => $user->preferredLanguage
                    ? [
                        'id' => $user->preferredLanguage->id,
                        'name' => $user->preferredLanguage->name,
                        'abbreviation' => $user->preferredLanguage->abbreviation,
                    ]
                    : null,
                'status' => $user->account_status,
                'can_change_status' => $this->canChangeStatus(request()->user(), $user),
                'level_id' => $user->level_id,
                ...$this->clientAccessFields($user),
                'level' => $user->level
                    ? [
                        'id' => $user->level->id,
                        'uuid' => $user->level->uuid,
                        'name' => $user->level->name,
                    ]
                    : null,
                'permission_overrides' => $user->permission_overrides ?? [],
                'mobile_permission_overrides' => $user->mobile_permission_overrides ?? [],
                'level_permissions' => collect(config('access.permissions', []))
                    ->keys()
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => $user->level?->hasPermission($permission) ?? false,
                    ]),
                'level_mobile_permissions' => collect(config('access.permissions', []))
                    ->keys()
                    ->mapWithKeys(fn (string $permission): array => [
                        $permission => $user->level?->hasMobilePermission($permission) ?? false,
                    ]),
                'emails' => $this->contactEmailPayload($user),
                'phones' => $user->phones
                    ->map(fn (UserPhone $phone): array => [
                        'country' => $phone->country ?: 'US',
                        'phone' => $phone->phone,
                        'is_primary' => $phone->is_primary,
                    ])
                    ->values(),
            ],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->canViewUserAccount($user), 404);
        $this->assertActorCanManageClientUser($request->user(), $user);
        $this->prepareMailbox($request);
        $this->prepareMicrosoftCredentials($request);
        $this->prepareCompany($request);
        $this->prepareEmployeeLink($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['nullable', 'integer', Rule::exists(ContactCompany::class, 'id')->whereNull('deleted_at')],
            'company_name' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:80'],
            'timezone' => ['nullable', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'date_of_birth' => ['nullable', 'date_format:m/d/Y'],
            'language_id' => ['nullable', 'integer', Rule::exists(Language::class, 'id')],
            'level_id' => ['required', 'integer', Rule::exists(UserLevel::class, 'id')],
            'additional_level_ids' => ['sometimes', 'array'],
            'additional_level_ids.*' => ['integer', Rule::exists(UserLevel::class, 'id')],
            'status' => ['sometimes', Rule::in(LoginLockout::STATUSES)],
            'status_reason' => ['nullable', 'string', 'max:500'],
            'password' => ['nullable', 'confirmed', Rules\Password::defaults()],
            ...$this->clientCompanyRules($user->id),
            ...UserContacts::rules(),
            ...$this->mailboxRules($request, $user),
            ...$this->microsoftCredentialRules($request),
        ]);

        [$emails, $phones] = UserContacts::prepare(
            $validated['emails'] ?? [],
            $validated['phones'] ?? [],
            $user,
        );

        $level = $this->canonicalAssignableLevel(UserLevel::findOrFail($validated['level_id']));
        $validated['level_id'] = $level->id;
        $levelChanged = (int) $user->level_id !== (int) $level->id;
        $this->assertActorCanAssignLevel($request->user(), $level);
        $this->assertClientCompany($level, $validated);
        $this->assertLevelScope($level, $validated);

        if ($level->isSuperAdminLevel()) {
            $company = $this->superAdminCompany();
            $validated['company_id'] = $company['id'];
            $validated['company_name'] = $company['name'];
            $validated['employee_uuid'] = '';
            $validated['employee_id'] = null;
        } elseif ($level->resolvedScope() === UserLevel::SCOPE_INTERNAL) {
            $validated['company_id'] = null;
            $validated['company_name'] = null;
            $validated['employee_uuid'] = '';
            $validated['employee_id'] = null;
        }

        $validated['company_id'] = $this->ensureSystemCompanyId($level, $validated['company_id'] ?? null);
        $this->assertEmployeeLink($user, $validated);
        [$companyId, $companyName] = $this->linkedCompany($validated['company_id'] ?? null, $validated['company_name'] ?? null);
        $companyName = $this->defaultParentCompanyName($level, $companyName);

        if (isset($validated['status']) && ! $level->isSuperAdminLevel() && $this->canChangeStatus($request->user(), $user)) {
            if ($validated['status'] !== $user->account_status && blank($validated['status_reason'] ?? null)) {
                throw ValidationException::withMessages(['status_reason' => 'Enter the reason for changing the status.']);
            }

            app(LoginLockout::class)->setStatus($user, $validated['status'], 'user_management', $request->user(), $validated['status_reason'] ?? null);
        }

        $avatar = $user->avatar;
        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }

            $avatar = $request->file('avatar')->store('avatars', 'public');
        }

        $password = ! empty($validated['password']) ? Hash::make($validated['password']) : null;
        $passwordChanged = $password !== null;
        $statusChanged = isset($validated['status']) && $validated['status'] !== $user->getOriginal('account_status') && $validated['status'] !== LoginLockout::ACTIVE;

        if (! UserProcedure::available()) {
            $user->fill([
                'name' => $validated['name'],
                'company_name' => $companyName,
                'contact_company_id' => $companyId,
                'job_title' => $this->position($validated['job_title'] ?? null),
                'email' => $validated['email'],
                'date_of_birth' => $this->dateOfBirth($validated['date_of_birth'] ?? null),
                'timezone' => UserTimezones::normalize($validated['timezone'] ?? null),
                'language_id' => $validated['language_id'] ?? null,
                'level_id' => $level->id,
                'role' => str($level->name)->lower()->replace(' ', '_')->toString(),
                'avatar' => $avatar,
            ]);

            if ($passwordChanged) {
                $user->password = $password;
            }
        }

        DB::transaction(function () use ($request, $user, $emails, $phones, $validated, $level, $companyId, $companyName, $avatar, $password): void {
            if (UserProcedure::available()) {
                UserProcedure::call(
                    UserProcedure::UPDATE,
                    $user->id,
                    $this->userProcedurePayload($request, $validated, $level, $emails, $phones, $companyId, $companyName, $avatar, $password, $user),
                );
                $user->refresh();
                if ($request->user()?->managesMicrosoft365()) {
                    MicrosoftAccountCatalog::applyToUser($user);
                }
            } else {
                $user->save();
                UserContacts::sync($user, $emails, $phones);
                $this->assignMailbox($request, $user, $validated);
                $this->assignMicrosoftCredentials($request, $user, $validated, $level);
                UserMemberships::syncAdditional($user->fresh(), $level->isSuperAdminLevel() || $level->resolvedScope() === UserLevel::SCOPE_INTERNAL ? [] : ($validated['additional_level_ids'] ?? []));
            }

            $this->rememberPosition($user->job_title);
            $this->syncClientCompany($request, $user, $level, $validated);
            $this->syncEmployeeLink($request, $user, $validated);
            $this->syncClientPermissionOverrides($request, $user->fresh() ?? $user, $level, $validated);
        });

        if (UserProcedure::available() && ($levelChanged || $passwordChanged || $statusChanged)) {
            SessionControl::invalidate(
                $user->fresh() ?? $user,
                keepCurrent: ! $statusChanged && (int) $request->user()?->id === (int) $user->id,
            );
        }

        if ($levelChanged) {
            PermissionRealtime::publish($user);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'User updated successfully.');
    }

    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->canOverrideUserPermissions($request->user(), $user), 403);
        abort_if($user->isSuperAdmin(), 422, 'Super Admin permissions cannot be overridden.');

        if (! Schema::hasColumns('users', ['permission_overrides', 'mobile_permission_overrides'])) {
            throw ValidationException::withMessages([
                'permission_overrides' => 'The permission override database migration has not been run yet.',
            ]);
        }

        $validated = $request->validate([
            'permission_overrides' => ['present', 'array'],
            'permission_overrides.*' => ['nullable', 'boolean'],
            'mobile_permission_overrides' => ['present', 'array'],
            'mobile_permission_overrides.*' => ['nullable', 'boolean'],
        ]);
        $keys = collect(config('access.permissions', []))->keys();
        $normalize = fn (array $overrides): array => $keys
            ->filter(fn (string $permission): bool => array_key_exists($permission, $overrides)
                && $overrides[$permission] !== null)
            ->mapWithKeys(fn (string $permission): array => [
                $permission => filter_var($overrides[$permission], FILTER_VALIDATE_BOOLEAN),
            ])
            ->all();

        $websiteOverrides = $normalize($validated['permission_overrides']);
        $mobileOverrides = $normalize($validated['mobile_permission_overrides']);

        DB::transaction(function () use ($user, $websiteOverrides, $mobileOverrides): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $lockedUser->forceFill([
                'permission_overrides' => $websiteOverrides,
                'mobile_permission_overrides' => $mobileOverrides,
            ])->saveOrFail();
            $saved = $lockedUser->fresh();

            if (! $this->overridesMatch($saved?->permission_overrides, $websiteOverrides)
                || ! $this->overridesMatch($saved?->mobile_permission_overrides, $mobileOverrides)) {
                throw ValidationException::withMessages([
                    'permission_overrides' => 'The permission overrides could not be verified after saving.',
                ]);
            }
        }, attempts: 3);

        PermissionRealtime::publish($user->fresh() ?? $user);

        return back()->with('success', "Individual permissions updated for {$user->name}.");
    }

    public function updateStatus(Request $request, User $user, LoginLockout $lockout): RedirectResponse
    {
        abort_unless($request->user()?->canViewUserAccount($user), 404);
        abort_unless($this->canChangeStatus($request->user(), $user), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(LoginLockout::STATUSES)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'notify_user' => ['sometimes', 'boolean'],
        ]);

        $lockout->setStatus($user, $validated['status'], 'user_management', $request->user(), trim($validated['reason']));

        $message = $user->name.' is now '.$validated['status'].'.';

        if ($request->boolean('notify_user')) {
            $message .= $lockout->notifyUser($user, $validated['status'])
                ? ' An email was sent to the user.'
                : ' The email to the user could not be sent.';
        }

        return back()->with('success', $message);
    }

    public function notifyBlockLog(Request $request, LoginBlockLog $log, LoginLockout $lockout): RedirectResponse
    {
        $user = User::query()->find($log->user_id);

        abort_unless($user !== null && $request->user()?->canViewUserAccount($user), 404);
        abort_unless($this->canChangeStatus($request->user(), $user), 403);

        $to = $request->validate(['email' => ['nullable', 'email:rfc', 'max:255']])['email'] ?? null;
        $to = filled($to) ? strtolower(trim($to)) : $user->email;

        if (! $lockout->notifyUser($user, $user->account_status, $to)) {
            return back()->with('error', 'The email to '.$to.' could not be sent. Try again.');
        }

        $message = 'Email sent to '.$to.'. Microsoft 365 accepted it for delivery.';

        if ($user->account_status === LoginLockout::ACTIVE) {
            $message .= ' This block log is removed after they sign in.';
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->canViewUserAccount($user), 404);
        abort_unless($this->canArchive($request->user(), $user), 403);

        $name = $user->name;

        if (UserProcedure::available()) {
            UserProcedure::call(UserProcedure::ARCHIVE, $user->id);
        } else {
            $user->delete();
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', $name.' was archived. Their emails and phones were archived and any employee record was set to inactive.');
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('archive-users'), 403);
        abort_unless($user->trashed(), 404);

        $user->restore();

        return redirect()
            ->route('admin.users.index', ['archived' => 1])
            ->with('success', $user->name.' was restored. Their emails and phones are back; check their employee status.');
    }

    private function canArchive(?User $actor, User $target): bool
    {
        return $actor instanceof User
            && $actor->hasPermission('archive-users')
            && $actor->isNot($target)
            && ! $target->isSuperAdmin();
    }

    private function canChangeStatus(?User $actor, User $target): bool
    {
        return $actor instanceof User
            && $actor->can('update-users')
            && $actor->isNot($target)
            && ! $this->userIsSuperAdmin($target);
    }

    private function prepareMailbox(Request $request): void
    {
        if (! $request->exists('microsoft_mailbox') || ! is_string($request->input('microsoft_mailbox'))) {
            return;
        }

        $request->merge([
            'microsoft_mailbox' => strtolower(trim($request->input('microsoft_mailbox'))),
        ]);
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    private function mailboxRules(Request $request, ?User $user = null): array
    {
        if (! $request->user()?->managesMicrosoft365()) {
            return [];
        }

        return [
            'microsoft_mailbox' => [
                'nullable',
                'string',
                'lowercase',
                'email:rfc',
                'max:255',
                Rule::unique(User::class, 'microsoft_mailbox')->ignore($user?->id),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function assignMailbox(Request $request, User $user, array $validated): void
    {
        if (! $request->user()?->managesMicrosoft365() || ! $request->exists('microsoft_mailbox')) {
            return;
        }

        $user->forceFill([
            'microsoft_mailbox' => $validated['microsoft_mailbox'] ?? null,
        ])->save();
    }

    private function prepareMicrosoftCredentials(Request $request): void
    {
        $credentials = [];

        foreach (['microsoft_tenant_id', 'microsoft_client_id', 'microsoft_client_secret_id'] as $field) {
            if (! $request->exists($field) || ! is_string($request->input($field))) {
                continue;
            }

            $credentials[$field] = strtolower(trim($request->input($field)));
        }

        if ($request->exists('microsoft_client_secret') && is_string($request->input('microsoft_client_secret'))) {
            $credentials['microsoft_client_secret'] = trim($request->input('microsoft_client_secret'));
        }

        if ($credentials !== []) {
            $request->merge($credentials);
        }
    }

    /**
     * @return array<string, list<ValidationRule|string|Closure>>
     */
    private function microsoftCredentialRules(Request $request): array
    {
        if (! $request->user()?->managesMicrosoft365() || ! $this->requestLevelIsSuperAdmin($request)) {
            return [];
        }

        return [
            'microsoft_tenant_id' => ['nullable', 'uuid'],
            'microsoft_client_id' => ['nullable', 'uuid'],
            'microsoft_client_secret_id' => ['nullable', 'uuid'],
            'microsoft_client_secret' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1) {
                        $fail('Enter the Microsoft secret Value. The Secret ID belongs in its own field.');
                    }
                },
            ],
            'remove_microsoft_client_secret' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function assignMicrosoftCredentials(Request $request, User $user, array $validated, UserLevel $level): void
    {
        if (! $request->user()?->managesMicrosoft365()) {
            return;
        }

        MicrosoftAccountCatalog::applyToUser($user->fresh() ?? $user);
    }

    private function assertActorCanAssignLevel(?User $actor, UserLevel $level): void
    {
        abort_if($level->isSuperAdminLevel() && ! $actor?->isSuperAdmin(), 403);
        abort_if(
            ($level->isClientLevel() || $level->resolvedScope() === UserLevel::SCOPE_CLIENT)
                && ! $actor?->canManageClientUsers(),
            403,
        );
    }

    private function assertActorCanManageClientUser(?User $actor, User $user): void
    {
        $user->loadMissing('level');

        abort_if(
            ($user->level?->isClientLevel() || $user->level?->resolvedScope() === UserLevel::SCOPE_CLIENT)
                && ! $actor?->canManageClientUsers(),
            403,
        );
    }

    private function canOverrideUserPermissions(?User $actor, User $user): bool
    {
        if (! $actor || $user->isSuperAdmin()) {
            return false;
        }

        $user->loadMissing('level');

        if ($user->level?->isClientLevel() || $user->level?->resolvedScope() === UserLevel::SCOPE_CLIENT) {
            return $actor->canManageClientUsers();
        }

        return $actor->hasPermission('manage-access');
    }

    private function requestLevelIsSuperAdmin(Request $request): bool
    {
        $levelId = $request->input('level_id');

        if (! is_numeric($levelId)) {
            return false;
        }

        return (bool) UserLevel::query()->find((int) $levelId)?->isSuperAdminLevel();
    }

    private function userIsSuperAdmin(User $user): bool
    {
        if (strtolower((string) $user->role) === 'super_admin') {
            return true;
        }

        return (bool) $user->level?->isSuperAdminLevel();
    }

    /**
     * @return array<string, int>
     */
    private function directoryStats(?User $actor): array
    {
        if (UserViews::available()) {
            return UserViews::directoryStats($actor);
        }

        $row = User::query()
            ->visibleTo($actor)
            ->withTrashed()
            ->selectRaw(UserViews::directoryStatsSelect())
            ->first();

        $clientCompanies = (int) DB::table('client_company_users')
            ->whereIn('user_id', User::query()->visibleTo($actor)->select('id'))
            ->distinct()
            ->count('client_company_id');

        return UserViews::directoryStatsPayload($row, $clientCompanies);
    }

    /**
     * @return list<array{event: string, label: string, occurred_on: string, impersonator: string|null}>
     */
    private function recentActivity(User $user): array
    {
        return UserActivity::query()
            ->where('user_id', $user->id)
            ->where(function ($query): void {
                $query->whereNull('page_name')
                    ->orWhere(function ($query): void {
                        $query->where('page_name', 'not like', '%Unread')
                            ->where('page_name', 'not like', '% Version')
                            ->where('page_name', 'not like', '%Reminders Due')
                            ->where('page_name', 'not like', '%Availability');
                    });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get(['event_type', 'action', 'page_name', 'metadata', 'occurred_at'])
            ->map(function (UserActivity $activity): array {
                $label = trim((string) ($activity->page_name ?: $activity->action));
                $text = match ($activity->event_type) {
                    'login' => 'Signed in',
                    'record_created' => $label !== '' ? "Created {$label}" : 'Created a record',
                    'record_updated' => $label !== '' ? "Updated {$label}" : 'Updated a record',
                    'record_deleted' => $label !== '' ? "Deleted {$label}" : 'Deleted a record',
                    default => $label !== '' ? $label : 'Opened a page',
                };
                $impersonator = trim((string) (is_array($activity->metadata) ? ($activity->metadata['impersonator_name'] ?? '') : ''));

                return [
                    'event' => (string) $activity->event_type,
                    'label' => $text,
                    'occurred_on' => $activity->occurred_at?->format('m/d/Y g:i A') ?? '',
                    'impersonator' => $impersonator !== '' ? $impersonator : null,
                ];
            })
            ->all();
    }

    private function usersPerPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 10);

        return in_array($perPage, [5, 10, 25, 50], true) ? $perPage : 10;
    }

    /**
     * @param  array<string, bool>|null  $stored
     * @param  array<string, bool>  $expected
     */
    /** @param array<string, mixed> $validated */
    private function syncClientPermissionOverrides(Request $request, User $user, UserLevel $level, array $validated): void
    {
        if (! $this->canOverrideUserPermissions($request->user(), $user)) {
            return;
        }

        if (! array_key_exists('permission_overrides', $validated) && ! array_key_exists('mobile_permission_overrides', $validated)) {
            return;
        }

        if (! Schema::hasColumns('users', ['permission_overrides', 'mobile_permission_overrides'])) {
            return;
        }

        $keys = collect(config('access.permissions', []))->keys();
        $normalize = fn (array $overrides): array => $keys
            ->filter(fn (string $permission): bool => array_key_exists($permission, $overrides)
                && $overrides[$permission] !== null)
            ->mapWithKeys(fn (string $permission): array => [
                $permission => filter_var($overrides[$permission], FILTER_VALIDATE_BOOLEAN),
            ])
            ->all();

        $websiteOverrides = $normalize($validated['permission_overrides'] ?? []);
        $mobileOverrides = $normalize($validated['mobile_permission_overrides'] ?? []);

        $user->forceFill([
            'permission_overrides' => $websiteOverrides,
            'mobile_permission_overrides' => $mobileOverrides,
        ])->save();

        PermissionRealtime::publish($user->fresh() ?? $user);

        if ($level->isClientLevel() || $level->resolvedScope() === UserLevel::SCOPE_CLIENT) {
            $fresh = $user->fresh() ?? $user;
            $company = ClientPortalAccess::company($fresh);

            if ($company) {
                $company->users()->updateExistingPivot($fresh->id, [
                    'can_view_progress' => $fresh->hasPermission('view-client-job-progress'),
                    'can_view_photos' => $fresh->hasPermission('view-project-photos'),
                    'can_view_videos' => $fresh->hasPermission('view-project-videos'),
                ]);
            }
        }
    }

    private function overridesMatch(?array $stored, array $expected): bool
    {
        $normalize = function (array $overrides): array {
            $overrides = array_map(fn (mixed $value): bool => (bool) $value, $overrides);
            ksort($overrides);

            return $overrides;
        };

        return $normalize($stored ?? []) === $normalize($expected);
    }

    private function companyName(mixed $value): ?string
    {
        $name = trim((string) $value);

        return $name === '' ? null : mb_substr($name, 0, 255);
    }

    private function prepareCompany(Request $request): void
    {
        $request->merge([
            'company_id' => $request->filled('company_id') ? $request->integer('company_id') : null,
        ]);
    }

    /**
     * @return list<array{email: string, is_primary: bool, is_two_factor: bool}>
     */
    private function contactEmailPayload(User $user): array
    {
        return $user->emails
            ->map(fn (UserEmail $email): array => [
                'email' => $email->email,
                'is_primary' => (bool) $email->is_primary,
                'is_two_factor' => (bool) $email->is_two_factor,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{company_id: int|null, company_name: string|null}
     */
    private function companyFields(User $user): array
    {
        if ($this->userIsSuperAdmin($user)) {
            $company = $this->superAdminCompany();

            return [
                'company_id' => $company['id'],
                'company_name' => $company['name'],
            ];
        }

        $company = $user->contact_company_id
            ? ContactCompany::query()->find($user->contact_company_id)
            : null;

        if (! $company instanceof ContactCompany && filled($user->company_name)) {
            $company = ContactCompany::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $user->company_name))])
                ->first();
        }

        return [
            'company_id' => $company?->id,
            'company_name' => $company?->name ?? $user->company_name,
        ];
    }

    /**
     * @return array{0: int|null, 1: string|null}
     */
    private function linkedCompany(mixed $id, mixed $name): array
    {
        $name = $this->companyName($name);
        $company = null;

        if (is_numeric($id)) {
            $company = ContactCompany::query()->find((int) $id);
        }

        if (! $company instanceof ContactCompany && $name !== null) {
            $company = ContactCompany::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();
        }

        if ($company instanceof ContactCompany) {
            return [$company->id, $company->name];
        }

        return [null, $name];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function companyChoices(?int $selectedId = null): array
    {
        return ContactCompany::query()
            ->where(function ($query) use ($selectedId): void {
                $query->where('is_active', true);

                if ($selectedId) {
                    $query->orWhere('id', $selectedId);
                }
            })
            ->orderBy('name')
            ->get()
            ->map(fn (ContactCompany $company): array => [
                'id' => $company->id,
                'name' => $company->name,
                'company_type' => $company->company_type ?: (UserScopeGuard::contactCompanyIsClient($company) ? 'client' : 'internal'),
                'is_client' => UserScopeGuard::contactCompanyIsClient($company),
                'client_portal_enabled' => (bool) ($company->client_portal_enabled ?? false),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: int, uuid: string, name: string}>
     */
    private function levels(): array
    {
        $choices = UserLevel::dropdownChoices();
        $levels = UserLevel::query()
            ->whereIn('id', collect($choices)->pluck('id'))
            ->get()
            ->keyBy('id');

        return collect($choices)
            ->map(function (array $choice) use ($levels): array {
                $level = $levels->get($choice['id']);

                return [
                    ...$choice,
                    'permissions' => $level
                        ? collect(array_keys(config('access.permissions', [])))
                            ->mapWithKeys(fn (string $permission): array => [
                                $permission => $level->hasPermission($permission),
                            ])
                            ->all()
                        : [],
                    'mobile_permissions' => $level
                        ? collect(array_keys(config('access.permissions', [])))
                            ->mapWithKeys(fn (string $permission): array => [
                                $permission => $level->hasMobilePermission($permission),
                            ])
                            ->all()
                        : [],
                ];
            })
            ->all();
    }

    /**
     * @return list<int>
     */
    private function additionalLevelIds(User $user): array
    {
        if (! UserMemberships::available()) {
            return [];
        }

        return $user->memberships()
            ->where('is_active', true)
            ->where('is_default', false)
            ->pluck('user_level_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string, abbreviation: string}>
     */
    private function languages(): array
    {
        if ($languages = UserViews::languageChoices()) {
            return $languages;
        }

        return Language::query()
            ->orderBy('name')
            ->get(['id', 'name', 'abbreviation'])
            ->map(fn (Language $language): array => [
                'id' => $language->id,
                'name' => $language->name,
                'abbreviation' => $language->abbreviation,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function positions(): array
    {
        if ($positions = UserViews::positions()) {
            return $positions;
        }

        $names = Profession::query()->orderBy('name')->pluck('name')
            ->merge(User::query()->whereNotNull('job_title')->where('job_title', '!=', '')->pluck('job_title'))
            ->merge(Employee::query()->whereNotNull('job_title')->where('job_title', '!=', '')->pluck('job_title'))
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

    private function rememberPosition(?string $position): void
    {
        if (! is_string($position) || $position === '') {
            return;
        }

        $exists = Profession::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($position)])
            ->exists();

        if ($exists) {
            return;
        }

        Profession::create(['name' => $position]);
    }

    private function position(mixed $value): ?string
    {
        $position = trim((string) $value);

        return $position === '' ? null : mb_substr($position, 0, 80);
    }

    /**
     * @return array{timezone: string|null, timezone_country: string|null, timezone_city: string|null}
     */
    private function timezoneFields(mixed $timezone): array
    {
        $zone = UserTimezones::describe($timezone);

        return [
            'timezone' => $zone['id'],
            'timezone_country' => $zone['country'],
            'timezone_city' => $zone['city'],
        ];
    }

    private function dateOfBirth(?string $dateOfBirth): ?string
    {
        if (! $dateOfBirth) {
            return null;
        }

        return CarbonImmutable::createFromFormat('m/d/Y', $dateOfBirth)
            ->toDateString();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  list<array{email: string, is_primary: bool, is_two_factor: bool}>  $emails
     * @param  list<array{country: string, phone: string, is_primary: bool}>  $phones
     * @return array<string, mixed>
     */
    private function userProcedurePayload(
        Request $request,
        array $validated,
        UserLevel $level,
        array $emails,
        array $phones,
        ?int $companyId,
        ?string $companyName,
        ?string $avatar,
        ?string $password,
        ?User $user = null,
    ): array {
        $employee = $this->requestedEmployee($validated);
        $clientCompanyId = null;
        $clearClientCompany = ! $this->isClientLevel($level);

        if (! $clearClientCompany) {
            $clientCompanyId = $this->resolvedClientCompanyId($validated);
        }

        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => str($level->name)->lower()->replace(' ', '_')->toString(),
            'level_id' => $level->id,
            'language_id' => $validated['language_id'] ?? null,
            'job_title' => $this->position($validated['job_title'] ?? null),
            'company_name' => $companyName,
            'contact_company_id' => $companyId,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'timezone' => UserTimezones::normalize($validated['timezone'] ?? null),
            'avatar' => $avatar,
            'employee_id' => $employee?->id,
            'emails' => $emails,
            'phones' => $phones,
            'additional_level_ids' => $level->isSuperAdminLevel() || $level->resolvedScope() === UserLevel::SCOPE_INTERNAL
                ? []
                : array_values($validated['additional_level_ids'] ?? []),
            'client_company_id' => $clientCompanyId,
            'clear_client_company' => $clearClientCompany,
            'client_company_master' => (bool) ($validated['client_company_master'] ?? false),
            'client_all_projects' => (bool) ($validated['client_all_projects'] ?? true),
            'can_view_progress' => $level->hasPermission('view-client-job-progress'),
            'can_view_photos' => $level->hasPermission('view-project-photos'),
            'can_view_videos' => $level->hasPermission('view-project-videos'),
            'invited_by' => $request->user()?->id,
        ];

        if ($password !== null) {
            $payload['password'] = $password;
        }

        if (isset($validated['status'])) {
            $payload['account_status'] = $validated['status'];
        }

        if (array_key_exists('permission_overrides', $validated) || array_key_exists('mobile_permission_overrides', $validated)) {
            $payload['permission_overrides'] = $validated['permission_overrides'] ?? [];
            $payload['mobile_permission_overrides'] = $validated['mobile_permission_overrides'] ?? [];
        }

        if ($request->user()?->managesMicrosoft365()) {
            if ($request->exists('microsoft_mailbox')) {
                $payload['microsoft_mailbox'] = $validated['microsoft_mailbox'] ?? null;
            }

            $mailbox = strtolower(trim((string) ($payload['microsoft_mailbox'] ?? $user?->microsoft_mailbox ?? '')));
            $account = $mailbox !== ''
                ? MicrosoftAccount::query()
                    ->where(function ($query) use ($mailbox): void {
                        $query->whereRaw('LOWER(username) = ?', [$mailbox])
                            ->orWhereRaw('LOWER(COALESCE(mailbox, \'\')) = ?', [$mailbox]);
                    })
                    ->first()
                : null;

            if (! $level->isSuperAdminLevel() || $account === null) {
                $payload['microsoft_tenant_id'] = null;
                $payload['microsoft_client_id'] = null;
                $payload['microsoft_client_secret'] = null;
                $payload['microsoft_client_secret_id'] = null;
            } else {
                $payload['microsoft_tenant_id'] = $account->tenant_id;
                $payload['microsoft_client_id'] = $account->client_id;
                $payload['microsoft_client_secret_id'] = $account->client_secret_id;

                if (filled($account->client_secret)) {
                    $payload['microsoft_client_secret'] = UserProcedure::encryptSecret((string) $account->client_secret);
                }
            }
        }

        if ($user !== null && ! array_key_exists('account_status', $payload)) {
            $payload['account_status'] = $user->account_status;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolvedClientCompanyId(array $validated): ?int
    {
        $uuid = $validated['client_company_uuid'] ?? null;

        if (blank($uuid)) {
            $name = trim((string) ($validated['client_company_name'] ?? ''));

            return $name === '' ? null : ClientCompany::query()->firstOrCreate(['name' => $name])->id;
        }

        if (str_starts_with((string) $uuid, self::DIRECTORY_PREFIX)) {
            $directory = ContactCompany::where('uuid', substr((string) $uuid, strlen(self::DIRECTORY_PREFIX)))->firstOrFail();
            $company = DirectoryClientCompany::sync($directory) ?? ClientCompany::firstOrCreate(
                ['contact_company_id' => $directory->id],
                ['name' => $directory->name],
            );

            return $company->id;
        }

        return ClientCompany::where('uuid', $uuid)->firstOrFail()->id;
    }
}
