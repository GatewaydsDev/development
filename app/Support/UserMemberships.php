<?php

namespace App\Support;

use App\Models\ClientCompany;
use App\Models\Company;
use App\Models\User;
use App\Models\UserCompanyMembership;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UserMemberships
{
    public static function available(): bool
    {
        return Schema::hasTable('user_company_memberships');
    }

    public static function ensureDefault(User $user): void
    {
        if (! self::available() || ! $user->level_id) {
            return;
        }

        $level = UserLevel::query()->find($user->level_id);

        if (! $level) {
            return;
        }

        $clientCompanyId = self::clientCompanyId($user);
        $companyId = $clientCompanyId ? null : self::internalCompanyId();

        $membership = UserCompanyMembership::query()->firstOrNew([
            'user_id' => $user->id,
            'user_level_id' => $level->id,
            'client_company_id' => $clientCompanyId,
            'company_id' => $companyId,
        ]);

        $membership->fill([
            'is_default' => true,
            'is_active' => true,
        ])->save();

        UserCompanyMembership::query()
            ->where('user_id', $user->id)
            ->whereKeyNot($membership->id)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }

    /**
     * @param  list<int>  $levelIds
     */
    public static function syncAdditional(User $user, array $levelIds): void
    {
        if (! self::available()) {
            return;
        }

        self::ensureDefault($user);

        $keep = collect($levelIds)
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        foreach ($keep as $levelId) {
            if ((int) $user->level_id === $levelId) {
                continue;
            }

            $level = UserLevel::query()->find($levelId);

            if (! $level) {
                continue;
            }

            self::assertStaffLevel($level);

            UserCompanyMembership::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'user_level_id' => $level->id,
                    'client_company_id' => null,
                    'company_id' => self::internalCompanyId(),
                ],
                [
                    'is_default' => false,
                    'is_active' => true,
                ],
            );
        }

        UserCompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('is_default', false)
            ->whereNull('client_company_id')
            ->where('user_level_id', '!=', (int) $user->level_id)
            ->when(
                $keep->isNotEmpty(),
                fn ($query) => $query->whereNotIn('user_level_id', $keep->all()),
            )
            ->update(['is_active' => false]);
    }

    public static function syncClient(User $user, ?ClientCompany $company, ?UserLevel $level = null): void
    {
        if (! self::available()) {
            return;
        }

        if ($company === null) {
            UserCompanyMembership::query()
                ->where('user_id', $user->id)
                ->whereNotNull('client_company_id')
                ->update(['is_active' => false, 'is_default' => false]);
            self::ensureDefault($user);

            return;
        }

        $level ??= $user->level;

        if (! $level) {
            return;
        }

        self::assertLevelAllowed($level, true);

        UserCompanyMembership::query()
            ->where('user_id', $user->id)
            ->whereNotNull('client_company_id')
            ->where('client_company_id', '!=', $company->id)
            ->update(['is_active' => false, 'is_default' => false]);

        $membership = UserCompanyMembership::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'client_company_id' => $company->id,
                'user_level_id' => $level->id,
            ],
            [
                'company_id' => null,
                'is_default' => true,
                'is_active' => true,
            ],
        );

        UserCompanyMembership::query()
            ->where('user_id', $user->id)
            ->whereKeyNot($membership->id)
            ->update(['is_default' => false]);
    }

    public static function assertStaffLevel(UserLevel $level): void
    {
        if ($level->isClientLevel() || $level->scope === UserLevel::SCOPE_CLIENT) {
            throw ValidationException::withMessages([
                'level_id' => 'Employee access can use an internal or system level only.',
            ]);
        }

        if ($level->deprecated) {
            throw ValidationException::withMessages([
                'level_id' => 'Choose Super Admin instead of the deprecated Super Administrator level.',
            ]);
        }
    }

    public static function assertLevelAllowed(UserLevel $level, bool $clientCompany): void
    {
        if ($level->deprecated) {
            throw ValidationException::withMessages([
                'level_id' => 'Choose Super Admin instead of the deprecated Super Administrator level.',
            ]);
        }

        if ($clientCompany) {
            if (! $level->isClientLevel() && $level->scope !== UserLevel::SCOPE_CLIENT) {
                throw ValidationException::withMessages([
                    'level_id' => 'A client company membership can use a client level only.',
                ]);
            }

            return;
        }

        if ($level->isClientLevel() || $level->scope === UserLevel::SCOPE_CLIENT) {
            throw ValidationException::withMessages([
                'level_id' => 'Choose a client company for a client level.',
            ]);
        }
    }

    public static function internalCompanyId(): ?int
    {
        if (! Schema::hasTable('companies')) {
            return null;
        }

        $id = Company::query()->where('is_active', true)->orderByDesc('id')->value('id');

        return $id ? (int) $id : null;
    }

    private static function clientCompanyId(User $user): ?int
    {
        if (! Schema::hasTable('client_company_users')) {
            return null;
        }

        $id = $user->clientCompanies()->value('client_companies.id');

        return $id ? (int) $id : null;
    }
}
