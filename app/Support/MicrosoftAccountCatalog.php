<?php

namespace App\Support;

use App\Models\MicrosoftAccount;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class MicrosoftAccountCatalog
{
    public static function seedDefaults(): void
    {
        if (! Schema::hasTable('microsoft_accounts')) {
            return;
        }

        foreach (MicrosoftAccountLookup::USERNAMES as $username) {
            $account = MicrosoftAccount::query()->firstOrNew(['username' => $username]);
            $source = self::sourceUser($username);

            if (! $account->exists) {
                $account->mailbox = $username;
            }

            if ($source instanceof User) {
                $account->mailbox = $account->mailbox ?: ($source->microsoft_mailbox ?: $username);
                $account->tenant_id = $account->tenant_id ?: $source->microsoft_tenant_id;
                $account->client_id = $account->client_id ?: $source->microsoft_client_id;
                $account->client_secret_id = $account->client_secret_id ?: $source->microsoft_client_secret_id;

                if (! filled($account->client_secret) && filled($source->microsoft_client_secret)) {
                    $account->client_secret = $source->microsoft_client_secret;
                }
            }

            $account->save();
        }

        self::syncFromUsers();
        self::fillMissingFromSharedSource();
        self::applyToUsers();
    }

    public static function fillMissingFromSharedSource(): void
    {
        if (! Schema::hasTable('microsoft_accounts')) {
            return;
        }

        $source = self::sharedCredentialSource();

        if ($source === null) {
            return;
        }

        MicrosoftAccount::query()
            ->orderBy('id')
            ->get()
            ->each(function (MicrosoftAccount $account) use ($source): void {
                $account->tenant_id = $account->tenant_id ?: $source['tenant_id'];
                $account->client_id = $account->client_id ?: $source['client_id'];
                $account->client_secret_id = $account->client_secret_id ?: $source['client_secret_id'];

                if (! filled($account->client_secret) && filled($source['client_secret'])) {
                    $account->client_secret = $source['client_secret'];
                }

                $account->save();
            });
    }

    public static function syncFromUsers(): void
    {
        if (! Schema::hasTable('microsoft_accounts') || ! Schema::hasTable('users')) {
            return;
        }

        User::query()
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->whereNotNull('microsoft_mailbox')
                        ->where('microsoft_mailbox', '!=', '');
                })->orWhere(function ($query): void {
                    $query->whereNotNull('microsoft_client_secret')
                        ->where('microsoft_client_secret', '!=', '');
                });
            })
            ->orderBy('id')
            ->get()
            ->each(function (User $user): void {
                $username = strtolower(trim((string) ($user->microsoft_mailbox ?: '')));

                if ($username === '' || filter_var($username, FILTER_VALIDATE_EMAIL) === false) {
                    return;
                }

                $account = MicrosoftAccount::query()->firstOrNew(['username' => $username]);
                $account->mailbox = $account->mailbox ?: $username;
                $account->tenant_id = $account->tenant_id ?: $user->microsoft_tenant_id;
                $account->client_id = $account->client_id ?: $user->microsoft_client_id;
                $account->client_secret_id = $account->client_secret_id ?: $user->microsoft_client_secret_id;

                if (! filled($account->client_secret) && filled($user->microsoft_client_secret)) {
                    $account->client_secret = $user->microsoft_client_secret;
                }

                $account->save();
            });
    }

    public static function applyToUsers(): void
    {
        if (! Schema::hasTable('microsoft_accounts') || ! Schema::hasTable('users')) {
            return;
        }

        MicrosoftAccount::query()
            ->orderBy('id')
            ->get()
            ->each(function (MicrosoftAccount $account): void {
                $mailbox = strtolower(trim((string) ($account->mailbox ?: $account->username)));

                User::query()
                    ->whereRaw('LOWER(COALESCE(microsoft_mailbox, \'\')) = ?', [$mailbox])
                    ->get()
                    ->each(fn (User $user) => self::applyToUser($user, $account));
            });
    }

    public static function applyToUser(User $user, ?MicrosoftAccount $account = null): void
    {
        $mailbox = strtolower(trim((string) $user->microsoft_mailbox));

        if ($mailbox === '') {
            $user->forceFill([
                'microsoft_tenant_id' => null,
                'microsoft_client_id' => null,
                'microsoft_client_secret_id' => null,
                'microsoft_client_secret' => null,
            ])->save();

            return;
        }

        $account ??= MicrosoftAccount::query()
            ->where(function ($query) use ($mailbox): void {
                $query->whereRaw('LOWER(username) = ?', [$mailbox])
                    ->orWhereRaw('LOWER(COALESCE(mailbox, \'\')) = ?', [$mailbox]);
            })
            ->first();

        if (! $account instanceof MicrosoftAccount) {
            return;
        }

        $user->loadMissing('level');

        if (! $user->level?->isSuperAdminLevel()) {
            $user->forceFill([
                'microsoft_tenant_id' => null,
                'microsoft_client_id' => null,
                'microsoft_client_secret_id' => null,
                'microsoft_client_secret' => null,
            ])->save();

            return;
        }

        $fill = [
            'microsoft_mailbox' => $mailbox,
            'microsoft_tenant_id' => $account->tenant_id ?: $user->microsoft_tenant_id,
            'microsoft_client_id' => $account->client_id ?: $user->microsoft_client_id,
            'microsoft_client_secret_id' => $account->client_secret_id ?: $user->microsoft_client_secret_id,
        ];

        if (filled($account->client_secret)) {
            $fill['microsoft_client_secret'] = $account->client_secret;
        }

        $user->forceFill($fill)->save();
    }

    /**
     * @return array{tenant_id: ?string, client_id: ?string, client_secret_id: ?string, client_secret: ?string}|null
     */
    private static function sharedCredentialSource(): ?array
    {
        $account = MicrosoftAccount::query()
            ->orderBy('id')
            ->get()
            ->first(fn (MicrosoftAccount $account): bool => filled($account->client_secret)
                || filled($account->tenant_id)
                || filled($account->client_id));

        if ($account instanceof MicrosoftAccount) {
            return [
                'tenant_id' => $account->tenant_id,
                'client_id' => $account->client_id,
                'client_secret_id' => $account->client_secret_id,
                'client_secret' => $account->client_secret,
            ];
        }

        if (Schema::hasTable('users')) {
            $user = User::query()
                ->where(function ($query): void {
                    $query->whereNotNull('microsoft_client_secret')
                        ->where('microsoft_client_secret', '!=', '');
                })
                ->orderBy('id')
                ->first();

            if ($user instanceof User) {
                return [
                    'tenant_id' => $user->microsoft_tenant_id,
                    'client_id' => $user->microsoft_client_id,
                    'client_secret_id' => $user->microsoft_client_secret_id,
                    'client_secret' => $user->microsoft_client_secret,
                ];
            }
        }

        $tenantId = trim((string) config('services.microsoft.tenant_id'));
        $clientId = trim((string) config('services.microsoft.client_id'));
        $secretId = trim((string) config('services.microsoft.client_secret_id'));
        $secret = trim((string) config('services.microsoft.client_secret'));

        if ($tenantId === '' && $clientId === '' && $secretId === '' && $secret === '') {
            return null;
        }

        return [
            'tenant_id' => $tenantId !== '' ? $tenantId : null,
            'client_id' => $clientId !== '' ? $clientId : null,
            'client_secret_id' => $secretId !== '' ? $secretId : null,
            'client_secret' => $secret !== '' ? $secret : null,
        ];
    }

    private static function sourceUser(string $username): ?User
    {
        if (! Schema::hasTable('users')) {
            return null;
        }

        return User::query()
            ->where(function ($query) use ($username): void {
                $query->whereRaw('LOWER(email) = ?', [$username])
                    ->orWhereRaw('LOWER(COALESCE(microsoft_mailbox, \'\')) = ?', [$username]);
            })
            ->orderByRaw('CASE WHEN microsoft_client_secret IS NULL OR microsoft_client_secret = \'\' THEN 1 ELSE 0 END')
            ->first();
    }
}
