<?php

namespace App\Support;

use App\Models\ClientCompany;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UserScopeGuard
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public static function assert(UserLevel $level, array $validated): void
    {
        if ($level->deprecated || (Schema::hasColumn('user_levels', 'is_deprecated') && $level->is_deprecated)) {
            throw ValidationException::withMessages([
                'level_id' => 'Choose an active user level.',
            ]);
        }

        $scope = $level->resolvedScope();
        $postedScope = $validated['user_scope'] ?? null;

        if (filled($postedScope) && $postedScope !== $scope) {
            throw ValidationException::withMessages([
                'level_id' => 'Choose a user level that belongs to the selected scope.',
            ]);
        }

        if ($scope === UserLevel::SCOPE_CLIENT) {
            self::assertClientCompany($validated);
            self::assertClientLevelName($level);

            return;
        }

        if ($scope === UserLevel::SCOPE_INTERNAL && filled($validated['company_id'] ?? null)) {
            $company = ContactCompany::query()->find((int) $validated['company_id']);

            if ($company && self::contactCompanyIsClient($company)) {
                throw ValidationException::withMessages([
                    'company_id' => 'A client company can use Client Admin, Client Coordinator, or Client Viewer only.',
                ]);
            }
        }

        if ($scope === UserLevel::SCOPE_SYSTEM && blank($validated['company_id'] ?? null) && blank($validated['company_name'] ?? null)) {
            // Parent company is assigned by the controller when the form leaves it blank.
        }

        if ($scope === UserLevel::SCOPE_SYSTEM && filled($validated['company_id'] ?? null)) {
            $company = ContactCompany::query()->find((int) $validated['company_id']);

            if ($company && self::contactCompanyIsClient($company)) {
                throw ValidationException::withMessages([
                    'company_id' => 'A client company can use Client Admin, Client Coordinator, or Client Viewer only.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function assertAdditionalLevels(UserLevel $level, array $validated): void
    {
        foreach ($validated['additional_level_ids'] ?? [] as $levelId) {
            $extra = UserLevel::query()->find((int) $levelId);

            if (! $extra) {
                continue;
            }

            if ($extra->deprecated || (Schema::hasColumn('user_levels', 'is_deprecated') && $extra->is_deprecated)) {
                throw ValidationException::withMessages([
                    'additional_level_ids' => 'Deprecated user levels cannot be assigned.',
                ]);
            }

            if ($level->isClientLevel() || $extra->isClientLevel()) {
                throw ValidationException::withMessages([
                    'additional_level_ids' => 'A client user can keep client levels only.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private static function assertClientCompany(array $validated): void
    {
        if (blank($validated['client_company_uuid'] ?? null) && blank($validated['client_company_name'] ?? null) && blank($validated['company_id'] ?? null)) {
            throw ValidationException::withMessages([
                'client_company_uuid' => 'Choose the client company this user belongs to.',
            ]);
        }

        if (filled($validated['company_id'] ?? null)) {
            $company = ContactCompany::query()->find((int) $validated['company_id']);

            if ($company && ! self::contactCompanyIsClient($company) && blank($validated['client_company_uuid'] ?? null) && blank($validated['client_company_name'] ?? null)) {
                throw ValidationException::withMessages([
                    'company_id' => 'Choose a client company for this portal user.',
                ]);
            }
        }

        $uuid = $validated['client_company_uuid'] ?? null;

        if (filled($uuid) && str_starts_with((string) $uuid, 'directory:')) {
            $directory = ContactCompany::query()->where('uuid', substr((string) $uuid, strlen('directory:')))->first();

            if ($directory && ! DirectoryClientCompany::directoryCompanyIsSelectable($directory)) {
                throw ValidationException::withMessages([
                    'client_company_uuid' => 'Choose a company marked as Client.',
                ]);
            }
        }

        if (filled($uuid) && ! str_starts_with((string) $uuid, 'directory:')) {
            $client = ClientCompany::query()->where('uuid', $uuid)->first();

            if ($client && ! $client->isClient()) {
                throw ValidationException::withMessages([
                    'client_company_uuid' => 'Choose a company marked as Client.',
                ]);
            }

            if ($client && ! $client->portalEnabled()) {
                throw ValidationException::withMessages([
                    'client_company_uuid' => 'Choose a client company with portal access enabled.',
                ]);
            }
        }
    }

    private static function assertClientLevelName(UserLevel $level): void
    {
        if (! $level->isClientLevel() || $level->name === UserLevel::CLIENT) {
            throw ValidationException::withMessages([
                'level_id' => 'Client portal users can use Client Admin, Client Coordinator, or Client Viewer only.',
            ]);
        }
    }

    public static function contactCompanyIsClient(ContactCompany $company): bool
    {
        if (Schema::hasColumn('contact_companies', 'is_client') && $company->is_client) {
            return true;
        }

        if (Schema::hasColumn('contact_companies', 'company_type') && $company->company_type === 'client') {
            return true;
        }

        return ClientCompany::query()->where('contact_company_id', $company->id)->exists();
    }
}
