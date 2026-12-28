<?php

namespace App\Support;

use App\Models\ClientCompany;
use App\Models\Company;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserCompanyMembership;
use App\Models\UserLevel;
use App\Services\UserActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AccessContext
{
    public const SESSION_LEVEL = 'active_user_level_id';

    public const SESSION_COMPANY = 'active_company_id';

    public const SESSION_CLIENT_COMPANY = 'active_client_company_id';

    public static function boot(?User $user, ?Request $request = null): void
    {
        if (! $user) {
            return;
        }

        $request ??= request();
        self::store($user, self::resolve($user, $request), $request);
    }

    public static function forget(?User $user = null): void
    {
        $request = request();

        if (! $request) {
            return;
        }

        if ($user) {
            $request->attributes->remove(self::attributeKey($user));

            return;
        }

        foreach (array_keys($request->attributes->all()) as $key) {
            if (is_string($key) && str_starts_with($key, 'access_context_')) {
                $request->attributes->remove($key);
            }
        }
    }

    public static function level(User $user): ?UserLevel
    {
        return self::state($user)['level'];
    }

    public static function actingAsSuperAdmin(User $user): bool
    {
        $level = self::level($user);

        return $level?->isSuperAdminLevel() === true && $level->scope !== UserLevel::SCOPE_CLIENT;
    }

    public static function companyId(User $user): ?int
    {
        $state = self::state($user);

        return $state['client_company_id'] ?? $state['company_id'];
    }

    public static function stateClientCompanyId(User $user): ?int
    {
        $id = self::state($user)['client_company_id'] ?? null;

        return $id ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(User $user): array
    {
        $state = self::state($user);
        $level = $state['level'];
        $choices = self::choices($user);

        return [
            'levelId' => $level?->id,
            'levelName' => $level?->name,
            'scope' => $level?->resolvedScope(),
            'companyId' => $state['client_company_id'] ?? $state['company_id'],
            'companyName' => self::companyName($state['company_id'], $state['client_company_id']),
            'companyKind' => $state['client_company_id'] ? 'client' : ($state['company_id'] ? 'internal' : null),
            'actingAsSuperAdmin' => self::actingAsSuperAdmin($user),
            'holdsSuperAdmin' => $user->isSuperAdmin(),
            'canSwitch' => count($choices) > 1,
            'choices' => $choices,
        ];
    }

    public static function switch(User $user, int $levelId, ?int $companyId, ?int $clientCompanyId, ?Request $request = null): void
    {
        $request ??= request();
        $membership = self::memberships($user)->first(function (UserCompanyMembership $row) use ($levelId, $companyId, $clientCompanyId): bool {
            return (int) $row->user_level_id === $levelId
                && (int) ($row->company_id ?? 0) === (int) ($companyId ?? 0)
                && (int) ($row->client_company_id ?? 0) === (int) ($clientCompanyId ?? 0);
        });

        if (! $membership && self::holdsSystemLevel($user, $levelId) && $clientCompanyId === null) {
            $membership = self::systemMembership($user, $levelId);
        }

        if (! $membership) {
            throw ValidationException::withMessages([
                'user_level_id' => 'Choose a company and user level assigned to this account.',
            ]);
        }

        $level = $membership->level ?? UserLevel::query()->find($membership->user_level_id);

        if ($level?->isSuperAdminLevel() && ! $user->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'user_level_id' => 'Only a Super Admin can switch back to Super Admin.',
            ]);
        }

        $previous = self::payload($user);
        AccessPermissionCache::forgetUser($user);

        $request->session()->put(self::SESSION_LEVEL, (int) $membership->user_level_id);
        $request->session()->put(self::SESSION_COMPANY, $membership->company_id);
        $request->session()->put(self::SESSION_CLIENT_COMPANY, $membership->client_company_id);

        self::forget($user);
        self::boot($user, $request);
        AccessPermissionCache::forgetUser($user);

        app(UserActivityLogger::class)->log(
            $user,
            UserActivity::TYPE_PERMISSION_CHANGED,
            $level?->isSuperAdminLevel() ? 'elevate access context' : 'switch access context',
            'Switched to '.($level?->name ?? 'another level').'.',
            $request,
            $user,
            [
                'from_level' => $previous['levelName'] ?? null,
                'to_level' => $level?->name,
                'company_id' => $membership->company_id,
                'client_company_id' => $membership->client_company_id,
            ],
            'Access context',
        );
    }

    /**
     * @return Collection<int, UserCompanyMembership>
     */
    public static function memberships(User $user): Collection
    {
        if (! UserMemberships::available()) {
            return collect();
        }

        UserMemberships::ensureDefault($user);

        return UserCompanyMembership::query()
            ->with(['level', 'company:id,name,legal_name', 'clientCompany:id,name'])
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function choices(User $user): array
    {
        $rows = self::memberships($user)
            ->filter(fn (UserCompanyMembership $row): bool => $row->level && ! $row->level->deprecated)
            ->map(fn (UserCompanyMembership $row): array => [
                'user_level_id' => (int) $row->user_level_id,
                'level_name' => $row->level?->name,
                'scope' => $row->level?->resolvedScope(),
                'company_id' => $row->company_id ? (int) $row->company_id : null,
                'client_company_id' => $row->client_company_id ? (int) $row->client_company_id : null,
                'company_name' => self::companyName($row->company_id, $row->client_company_id),
                'is_default' => (bool) $row->is_default,
            ])
            ->values();

        if ($user->isSuperAdmin() && ! $rows->contains(fn (array $row): bool => UserLevel::isSuperAdminName($row['level_name'] ?? null))) {
            $system = UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->first();

            if ($system) {
                $rows->prepend([
                    'user_level_id' => (int) $system->id,
                    'level_name' => $system->name,
                    'scope' => UserLevel::SCOPE_SYSTEM,
                    'company_id' => UserMemberships::internalCompanyId(),
                    'client_company_id' => null,
                    'company_name' => self::companyName(UserMemberships::internalCompanyId(), null),
                    'is_default' => true,
                ]);
            }
        }

        return $rows->all();
    }

    /**
     * @return array{level: ?UserLevel, company_id: ?int, client_company_id: ?int}
     */
    private static function state(User $user): array
    {
        $request = request();
        $cached = $request?->attributes->get(self::attributeKey($user));

        if (is_array($cached)) {
            return $cached;
        }

        $state = self::resolve($user, $request);
        self::store($user, $state, $request);

        return $state;
    }

    /**
     * @param  array{level: ?UserLevel, company_id: ?int, client_company_id: ?int}  $state
     */
    private static function store(User $user, array $state, ?Request $request): void
    {
        $request?->attributes->set(self::attributeKey($user), $state);
    }

    private static function attributeKey(User $user): string
    {
        return 'access_context_'.$user->id;
    }

    /**
     * @return array{level: ?UserLevel, company_id: ?int, client_company_id: ?int}
     */
    private static function resolve(User $user, ?Request $request): array
    {
        $sessionLevel = $request?->hasSession() ? $request->session()->get(self::SESSION_LEVEL) : null;
        $sessionCompany = $request?->hasSession() ? $request->session()->get(self::SESSION_COMPANY) : null;
        $sessionClient = $request?->hasSession() ? $request->session()->get(self::SESSION_CLIENT_COMPANY) : null;

        if (is_numeric($sessionLevel)) {
            $match = self::memberships($user)->first(
                fn (UserCompanyMembership $row): bool => (int) $row->user_level_id === (int) $sessionLevel
                    && (int) ($row->company_id ?? 0) === (int) ($sessionCompany ?? 0)
                    && (int) ($row->client_company_id ?? 0) === (int) ($sessionClient ?? 0),
            );

            if ($match?->level) {
                return [
                    'level' => $match->level,
                    'company_id' => $match->company_id ? (int) $match->company_id : null,
                    'client_company_id' => $match->client_company_id ? (int) $match->client_company_id : null,
                ];
            }

            if (self::holdsSystemLevel($user, (int) $sessionLevel)) {
                $level = UserLevel::query()->find((int) $sessionLevel);

                return [
                    'level' => $level,
                    'company_id' => is_numeric($sessionCompany) ? (int) $sessionCompany : UserMemberships::internalCompanyId(),
                    'client_company_id' => null,
                ];
            }
        }

        if ($user->isSuperAdmin()) {
            $system = UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->first()
                ?? $user->level;

            return [
                'level' => $system,
                'company_id' => UserMemberships::internalCompanyId(),
                'client_company_id' => null,
            ];
        }

        $default = self::memberships($user)->firstWhere('is_default', true) ?? self::memberships($user)->first();
        $user->loadMissing('level');

        return [
            'level' => $default?->level ?? $user->level,
            'company_id' => $default?->company_id ? (int) $default->company_id : UserMemberships::internalCompanyId(),
            'client_company_id' => $default?->client_company_id ? (int) $default->client_company_id : null,
        ];
    }

    private static function holdsSystemLevel(User $user, int $levelId): bool
    {
        if (! $user->isSuperAdmin()) {
            return false;
        }

        $level = UserLevel::query()->find($levelId);

        return $level?->isSuperAdminLevel() === true;
    }

    private static function systemMembership(User $user, int $levelId): ?UserCompanyMembership
    {
        $level = UserLevel::query()->find($levelId);

        if (! $level) {
            return null;
        }

        $membership = new UserCompanyMembership([
            'user_id' => $user->id,
            'company_id' => UserMemberships::internalCompanyId(),
            'client_company_id' => null,
            'user_level_id' => $level->id,
            'is_default' => true,
            'is_active' => true,
        ]);
        $membership->setRelation('level', $level);

        return $membership;
    }

    private static function companyName(?int $companyId, ?int $clientCompanyId): ?string
    {
        if ($clientCompanyId && Schema::hasTable('client_companies')) {
            return ClientCompany::query()->whereKey($clientCompanyId)->value('name');
        }

        if ($companyId && Schema::hasTable('companies')) {
            $company = Company::query()->find($companyId);

            return $company?->legal_name ?: $company?->name;
        }

        return null;
    }
}
