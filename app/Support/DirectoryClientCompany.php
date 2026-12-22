<?php

namespace App\Support;

use App\Models\ClientCompany;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DirectoryClientCompany
{
    public static function sync(ContactCompany $company): ?ClientCompany
    {
        $isClient = UserScopeGuard::contactCompanyIsClient($company);
        $portalEnabled = $isClient && (bool) ($company->client_portal_enabled ?? false);
        $client = ClientCompany::query()->where('contact_company_id', $company->id)->first();

        if (! $isClient) {
            if ($client) {
                $client->forceFill([
                    'name' => $company->name,
                    'is_client' => false,
                    'portal_enabled' => false,
                    'client_portal_enabled' => false,
                ])->save();
            }

            return $client;
        }

        $attributes = [
            'name' => $company->name,
            'company_type' => 'client',
            'is_client' => true,
            'portal_enabled' => $portalEnabled,
            'client_portal_enabled' => $portalEnabled,
        ];

        if ($client) {
            $client->forceFill($attributes)->save();

            return $client->fresh();
        }

        return ClientCompany::query()->create([
            'contact_company_id' => $company->id,
            ...$attributes,
        ]);
    }

    /**
     * @return list<array{id: int, name: string, description: string, scope: string, permissions: array<string, bool>, mobile_permissions: array<string, bool>}>
     */
    public static function clientLevels(): array
    {
        $choices = collect(UserLevel::dropdownChoices(false, [UserLevel::SCOPE_CLIENT]))
            ->reject(fn (array $level): bool => ($level['name'] ?? null) === UserLevel::CLIENT);
        $records = UserLevel::query()->whereIn('id', $choices->pluck('id'))->get()->keyBy('id');

        return $choices
            ->map(function (array $level) use ($records): array {
                $record = $records->get($level['id']);
                $permissions = is_array($record?->permissions) ? $record->permissions : ($record?->defaultPermissions() ?? []);
                $mobile = is_array($record?->mobile_permissions) ? $record->mobile_permissions : $permissions;

                return [
                    'id' => $level['id'],
                    'name' => $level['name'],
                    'description' => $level['description'] ?? UserLevelCatalog::descriptionFor($level['name'] ?? null),
                    'scope' => $level['scope'] ?? UserLevel::SCOPE_CLIENT,
                    'permissions' => $permissions,
                    'mobile_permissions' => $mobile,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{key: string, name: string, description: string}>
     */
    public static function clientPermissionChoices(): array
    {
        $keys = [
            'view-client-portal',
            'view-assigned-projects',
            'view-client-job-progress',
            'view-project-photos',
            'view-project-videos',
            'upload-project-photos',
            'post-project-inquiries',
            'view-client-quotations',
            'approve-client-quotations',
            'manage-client-team',
        ];

        return collect(UserLevelAccess::catalog())
            ->filter(fn (array $permission): bool => in_array($permission['key'], $keys, true))
            ->map(fn (array $permission): array => [
                'key' => $permission['key'],
                'name' => $permission['name'],
                'description' => $permission['description'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{uuid: string, name: string, email: string, level_id: int|null, level_name: string|null, is_master: bool}>
     */
    public static function portalUsers(?ContactCompany $company): array
    {
        if (! $company) {
            return [];
        }

        $client = ClientCompany::query()->where('contact_company_id', $company->id)->first();

        if (! $client) {
            return [];
        }

        return $client->users()
            ->with('level:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'user_id' => $user->id,
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => strtolower(trim((string) $user->email)),
                'level_id' => $user->level_id,
                'level_name' => $user->level?->name,
                'is_master' => (bool) $user->pivot?->is_master,
                'permission_overrides' => $user->permission_overrides ?? [],
                'mobile_permission_overrides' => $user->mobile_permission_overrides ?? [],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public static function syncUsers(ContactCompany $company, array $rows, ?User $actor): void
    {
        $client = self::sync($company);

        if (! $client || ! UserScopeGuard::contactCompanyIsClient($company)) {
            return;
        }

        if (! $client->portalEnabled() && $rows !== []) {
            throw ValidationException::withMessages([
                'portal_users' => 'Turn on client portal access before adding company employees.',
            ]);
        }

        $keep = [];

        foreach ($rows as $index => $row) {
            $level = UserLevel::query()->find((int) ($row['level_id'] ?? 0));

            if (! $level || ! $level->isClientLevel() || $level->name === UserLevel::CLIENT) {
                throw ValidationException::withMessages([
                    "portal_users.{$index}.level_id" => 'Company employees can use Client Admin, Client Coordinator, or Client Viewer only.',
                ]);
            }

            $uuid = trim((string) ($row['uuid'] ?? ''));
            $employeeUuid = trim((string) ($row['employee_uuid'] ?? ''));
            $employee = $employeeUuid !== '' ? Employee::query()->with('user')->where('uuid', $employeeUuid)->first() : null;

            if ($employeeUuid !== '' && ! $employee) {
                throw ValidationException::withMessages([
                    "portal_users.{$index}.employee_uuid" => 'Select an employee who does not have a company yet.',
                ]);
            }

            if ($employee && $employee->contact_company_id && (int) $employee->contact_company_id !== (int) $company->id) {
                throw ValidationException::withMessages([
                    "portal_users.{$index}.employee_uuid" => 'This employee already belongs to another company.',
                ]);
            }

            if ($employee) {
                $row['name'] = $employee->fullName();
            }

            if ($uuid === '' && $employee?->user?->uuid) {
                $uuid = (string) $employee->user->uuid;
            }

            $master = (bool) ($row['is_master'] ?? false) && UserLevel::managesClientTeam($level->name);

            if ($uuid !== '') {
                $user = User::query()->where('uuid', $uuid)->first();

                if (! $user) {
                    throw ValidationException::withMessages([
                        "portal_users.{$index}.uuid" => 'This company user could not be found.',
                    ]);
                }

                $alreadyOnCompany = $client->users()->whereKey($user->id)->exists();

                if (! $alreadyOnCompany && $user->clientCompanies()->whereKeyNot($client->id)->exists()) {
                    throw ValidationException::withMessages([
                        "portal_users.{$index}.email" => 'This person already belongs to a client company.',
                    ]);
                }

                $email = strtolower(trim((string) $row['email']));
                $taken = User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->whereKeyNot($user->id)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages([
                        "portal_users.{$index}.email" => 'This username is already in use.',
                    ]);
                }

                $user->forceFill([
                    'name' => trim((string) $row['name']),
                    'email' => $email,
                    'level_id' => $level->id,
                ])->save();

                if (filled($row['password'] ?? null)) {
                    $user->forceFill(['password' => Hash::make((string) $row['password'])])->save();
                }

                ClientCompanyTeam::place($client, $user->fresh(), $master, $actor, ['all_projects' => true]);
                self::syncOverrides($user->fresh() ?? $user, $row, $actor);
                self::syncEmployee($company, $user->fresh() ?? $user, $row);
                $keep[] = $user->id;

                continue;
            }

            $email = strtolower(trim((string) $row['email']));
            $existing = User::query()->where('email', $email)->first();

            if ($existing && $client->users()->whereKey($existing->id)->exists()) {
                throw ValidationException::withMessages([
                    "portal_users.{$index}.email" => 'This person already belongs to the company.',
                ]);
            }

            $result = ClientCompanyTeam::add(
                $client,
                trim((string) $row['name']),
                $email,
                UserLevel::managesClientTeam($level->name),
                $master,
                true,
                [],
                $actor,
                $level,
            );

            if (filled($row['password'] ?? null)) {
                $result['user']->forceFill(['password' => Hash::make((string) $row['password'])])->save();
            }

            self::syncOverrides($result['user']->fresh() ?? $result['user'], $row, $actor);
            self::syncEmployee($company, $result['user']->fresh() ?? $result['user'], $row);
            $keep[] = $result['user']->id;
        }

        $client->users()->get()->each(function (User $member) use ($client, $company, $keep): void {
            if (! in_array($member->id, $keep, true)) {
                self::detachEmployee($company, $member);
                ClientCompanyTeam::remove($client, $member);
            }
        });

        self::detachOrphanEmployees($company, $keep);
    }

    /**
     * @return list<array{uuid: string, name: string, email: string, user_uuid: string|null, user_id: int|null, user_email: string|null}>
     */
    public static function selectableEmployees(?ContactCompany $company = null): array
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return [];
        }

        return Employee::query()
            ->with('user:id,uuid,email')
            ->where(function ($query) use ($company): void {
                $query->whereNull('contact_company_id');

                if ($company) {
                    $query->orWhere('contact_company_id', $company->id);
                }
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(function (Employee $employee): array {
                $user = $employee->user ?? ($employee->user_id ? User::query()->find($employee->user_id) : null);

                return [
                    'uuid' => $employee->uuid,
                    'name' => $employee->fullName(),
                    'email' => strtolower(trim((string) $employee->email)),
                    'user_uuid' => $user?->uuid,
                    'user_id' => $user?->id ?? $employee->user_id,
                    'user_email' => $user?->email ? strtolower(trim((string) $user->email)) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{employee_uuid: string|null, uuid: string, name: string, email: string, level_id: int|null, level_name: string|null, is_master: bool, permission_overrides: array<string, bool>, mobile_permission_overrides: array<string, bool>}>
     */
    public static function companyEmployees(?ContactCompany $company): array
    {
        $portalUsers = collect(self::portalUsers($company))->keyBy('email');

        if (! $company || ! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return $portalUsers->values()->map(fn (array $user): array => [
                'employee_uuid' => null,
                ...$user,
            ])->all();
        }

        $employees = Employee::query()
            ->where('contact_company_id', $company->id)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
        $portalByUserId = $portalUsers->keyBy('user_id');

        $rows = $employees->map(function (Employee $employee) use ($portalUsers, $portalByUserId): array {
            $email = strtolower(trim((string) $employee->email));
            $portal = $portalUsers->get($email) ?? ($employee->user_id ? $portalByUserId->get($employee->user_id) : null);

            return [
                'employee_uuid' => $employee->uuid,
                'uuid' => $portal['uuid'] ?? '',
                'name' => $portal['name'] ?? trim($employee->first_name.' '.$employee->last_name),
                'email' => $portal['email'] ?? $employee->email,
                'level_id' => $portal['level_id'] ?? null,
                'level_name' => $portal['level_name'] ?? null,
                'is_master' => (bool) ($portal['is_master'] ?? false),
                'permission_overrides' => $portal['permission_overrides'] ?? [],
                'mobile_permission_overrides' => $portal['mobile_permission_overrides'] ?? [],
            ];
        });

        $seen = $rows->pluck('email')->map(fn ($email) => strtolower(trim((string) $email)))->all();

        $portalUsers->each(function (array $user) use ($rows, $seen): void {
            if (! in_array(strtolower(trim((string) $user['email'])), $seen, true)) {
                $rows->push([
                    'employee_uuid' => null,
                    ...$user,
                ]);
            }
        });

        return $rows->values()->all();
    }

    /**
     * @return list<array{name: string, email: string, level_name: string|null, skills: list<string>, hire_date: string|null, date_of_birth: string|null, created_on: string|null}>
     */
    public static function listedEmployees(?ContactCompany $company): array
    {
        if (! $company || ! UserScopeGuard::contactCompanyIsClient($company)) {
            return [];
        }

        $employees = collect(self::companyEmployees($company));
        $detailsByUuid = [];

        if (
            Schema::hasTable('employees')
            && Schema::hasTable('skills')
            && Schema::hasTable('employee_skill')
        ) {
            $uuids = $employees->pluck('employee_uuid')->filter()->values()->all();

            if ($uuids !== []) {
                $detailsByUuid = Employee::query()
                    ->whereIn('uuid', $uuids)
                    ->with(['skills:id,name'])
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(fn (Employee $employee): array => [
                        $employee->uuid => [
                            'id' => $employee->id,
                            'hire_date' => $employee->hire_date?->format('m/d/Y'),
                            'date_of_birth' => $employee->date_of_birth?->format('m/d/Y'),
                            'created_on' => $employee->created_at?->format('m/d/Y'),
                            'skills' => $employee->skills
                                ->sortBy('id')
                                ->pluck('name')
                                ->values()
                                ->all(),
                        ],
                    ])
                    ->all();
            }
        }

        return $employees
            ->map(function (array $row) use ($detailsByUuid): array {
                $details = is_string($row['employee_uuid'] ?? null)
                    ? ($detailsByUuid[$row['employee_uuid']] ?? [])
                    : [];

                return [
                    'id' => $details['id'] ?? null,
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'level_name' => $row['level_name'],
                    'skills' => $details['skills'] ?? [],
                    'hire_date' => $details['hire_date'] ?? null,
                    'date_of_birth' => $details['date_of_birth'] ?? null,
                    'created_on' => $details['created_on'] ?? null,
                ];
            })
            ->sortBy(fn (array $row): int => (int) ($row['id'] ?? PHP_INT_MAX))
            ->map(fn (array $row): array => [
                'name' => $row['name'],
                'email' => $row['email'],
                'level_name' => $row['level_name'],
                'skills' => $row['skills'],
                'hire_date' => $row['hire_date'],
                'date_of_birth' => $row['date_of_birth'],
                'created_on' => $row['created_on'],
            ])
            ->values()
            ->all();
    }

    public static function clearCompanyEmployees(ContactCompany $company): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return;
        }

        $userIds = Employee::query()
            ->where('contact_company_id', $company->id)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        Employee::query()
            ->where('contact_company_id', $company->id)
            ->update([
                'contact_company_id' => null,
                'user_id' => null,
            ]);

        if ($userIds->isNotEmpty()) {
            User::query()->whereIn('id', $userIds)->update(['employee_id' => null]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function syncOverrides(User $user, array $row, ?User $actor): void
    {
        if (! $actor?->canManageClientUsers()) {
            return;
        }

        if (! array_key_exists('permission_overrides', $row) && ! array_key_exists('mobile_permission_overrides', $row)) {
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

        $user->forceFill([
            'permission_overrides' => $normalize(is_array($row['permission_overrides'] ?? null) ? $row['permission_overrides'] : []),
            'mobile_permission_overrides' => $normalize(is_array($row['mobile_permission_overrides'] ?? null) ? $row['mobile_permission_overrides'] : []),
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function syncEmployee(ContactCompany $company, User $user, array $row): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return;
        }

        $email = strtolower(trim((string) ($row['email'] ?? $user->email)));
        $name = trim((string) ($row['name'] ?? $user->name));
        [$firstName, $lastName] = self::splitName($name);
        $employeeUuid = trim((string) ($row['employee_uuid'] ?? ''));

        $employee = $employeeUuid !== ''
            ? Employee::query()->where('uuid', $employeeUuid)->first()
            : null;
        $employee ??= Employee::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        $employee ??= $user->employee_id ? Employee::query()->find($user->employee_id) : null;

        if ($employee && $employee->contact_company_id && (int) $employee->contact_company_id !== (int) $company->id) {
            throw ValidationException::withMessages([
                'portal_users' => 'This employee already belongs to another company.',
            ]);
        }

        $attributes = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $employee?->email ?: $email,
            'contact_company_id' => $company->id,
            'employment_status' => $employee?->employment_status ?: Employee::STATUS_ACTIVE,
            'user_id' => $user->id,
        ];

        if ($employee) {
            $employee->forceFill($attributes)->save();
        } else {
            $employee = Employee::query()->create($attributes);
        }

        $user->forceFill([
            'employee_id' => $employee->id,
            'contact_company_id' => $company->id,
        ])->save();
    }

    private static function detachEmployee(ContactCompany $company, User $user): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return;
        }

        Employee::query()
            ->where('contact_company_id', $company->id)
            ->where(function ($query) use ($user): void {
                $query->where('user_id', $user->id);

                if ($user->employee_id) {
                    $query->orWhere('id', $user->employee_id);
                }
            })
            ->update([
                'contact_company_id' => null,
                'user_id' => null,
            ]);

        $user->forceFill(['employee_id' => null])->save();
    }

    /**
     * @param  list<int>  $keepUserIds
     */
    private static function detachOrphanEmployees(ContactCompany $company, array $keepUserIds): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return;
        }

        Employee::query()
            ->where('contact_company_id', $company->id)
            ->when(
                $keepUserIds === [],
                fn ($query) => $query,
                fn ($query) => $query->where(function ($query) use ($keepUserIds): void {
                    $query->whereNull('user_id')->orWhereNotIn('user_id', $keepUserIds);
                }),
            )
            ->update([
                'contact_company_id' => null,
                'user_id' => null,
            ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'Employee';
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $first;

        return [$first, $last];
    }

    public static function directoryCompanyIsSelectable(ContactCompany $company): bool
    {
        if (! $company->is_active) {
            return false;
        }

        if (! UserScopeGuard::contactCompanyIsClient($company)) {
            return false;
        }

        if (Schema::hasColumn('contact_companies', 'client_portal_enabled') && $company->client_portal_enabled === false) {
            return false;
        }

        return true;
    }
}
