<?php

namespace App\Support;

use App\Models\ContactDirectory\ContactCompany;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Validation\ValidationException;

class EmployeeAccount
{
    public static function sync(
        Employee $employee,
        ?UserLevel $level,
        ?string $password,
        ?string $originalEmail = null,
    ): ?User {
        if ($level === null) {
            return $employee->user;
        }

        if ($level->isSuperAdminLevel()) {
            throw ValidationException::withMessages([
                'account_level_id' => 'Choose a level other than Super Admin.',
            ]);
        }

        $clientLevel = $level->isClientLevel() || $level->resolvedScope() === UserLevel::SCOPE_CLIENT;

        if ($clientLevel) {
            self::assertClientCompanyLevel($employee, $level);
        } else {
            UserMemberships::assertStaffLevel($level);
        }

        $email = strtolower(trim((string) $employee->email));
        $emailChanged = $originalEmail === null
            || strtolower(trim($originalEmail)) !== $email;
        $existing = $employee->user_id
            ? User::query()->find($employee->user_id)
            : null;

        if (! $emailChanged && ! $existing) {
            $existing = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
        }

        if ($existing?->isSuperAdmin()) {
            if ($emailChanged) {
                throw ValidationException::withMessages([
                    'email' => 'This email is already used by another login.',
                ]);
            }

            UserEmployeeLink::sync($existing, $employee);

            return $existing->fresh();
        }

        if ($emailChanged) {
            $emailTaken = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
                ->exists();

            if ($emailTaken) {
                throw ValidationException::withMessages([
                    'email' => 'This email is already used by another login.',
                ]);
            }
        }

        $attributes = [
            'name' => trim($employee->first_name.' '.$employee->last_name),
            'email' => $email,
            'level_id' => $level->id,
            'role' => $level->name === UserLevel::FOREMAN
                ? 'foreman'
                : str($level->name)->lower()->replace(' ', '_')->toString(),
        ];

        if ($clientLevel && $employee->contact_company_id) {
            $attributes['contact_company_id'] = $employee->contact_company_id;
        }

        if ($password !== null && $password !== '') {
            $attributes['password'] = $password;
        }

        if ($existing) {
            $existing->update($attributes);
            UserEmployeeLink::sync($existing, $employee);
            $user = $existing->fresh();
        } else {
            if ($password === null || $password === '') {
                throw ValidationException::withMessages([
                    'account_password' => 'Enter a password for the app login.',
                ]);
            }

            $user = User::query()->create($attributes);
            UserEmployeeLink::sync($user, $employee);
            $user = $user->fresh();
        }

        if ($clientLevel && $user) {
            self::placeOnClientCompany($employee, $user);
        }

        return $user?->fresh();
    }

    public static function levelFor(string $role): UserLevel
    {
        $name = $role === 'foreman' ? UserLevel::FOREMAN : UserLevel::EMPLOYEE;
        $level = UserLevel::query()->firstOrCreate(['name' => $name]);

        if ($level->permissions === null) {
            $permissions = $level->defaultPermissions();
            $level->forceFill([
                'permissions' => $permissions,
                'mobile_permissions' => $permissions,
            ])->save();
        }

        return $level;
    }

    private static function assertClientCompanyLevel(Employee $employee, UserLevel $level): void
    {
        if ($level->name === UserLevel::CLIENT || ! $level->isClientLevel()) {
            throw ValidationException::withMessages([
                'account_level_id' => 'Company employees can use Client Admin, Client Coordinator, or Client Viewer only.',
            ]);
        }

        $company = $employee->contact_company_id
            ? ContactCompany::query()->find($employee->contact_company_id)
            : null;

        if (! $company || ! UserScopeGuard::contactCompanyIsClient($company)) {
            throw ValidationException::withMessages([
                'contact_company_id' => 'Choose a client company before using Client Viewer.',
                'account_level_id' => 'Client Viewer needs a client company on this employee.',
            ]);
        }

        $client = DirectoryClientCompany::sync($company);

        if (! $client || ! $client->portalEnabled()) {
            throw ValidationException::withMessages([
                'contact_company_id' => 'Turn on client portal access for this company before adding a Client Viewer login.',
            ]);
        }
    }

    private static function placeOnClientCompany(Employee $employee, User $user): void
    {
        $company = $employee->contact_company_id
            ? ContactCompany::query()->find($employee->contact_company_id)
            : null;

        if (! $company) {
            return;
        }

        $client = DirectoryClientCompany::sync($company);

        if (! $client) {
            return;
        }

        $user->forceFill(['contact_company_id' => $company->id])->save();
        ClientCompanyTeam::place($client, $user->fresh() ?? $user, false, auth()->user(), ['all_projects' => true]);
        UserMemberships::ensureDefault($user->fresh() ?? $user);
    }
}
