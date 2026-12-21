<?php

namespace App\Support;

use App\Models\MicrosoftAccount;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class MicrosoftAccountLookup
{
    /**
     * @var list<string>
     */
    public const USERNAMES = [
        'ricardo@gateway-ds.com',
        'larryd@gateway-ds.com',
        'sales@gateway-ds.com',
    ];

    /**
     * @return list<string>
     */
    public static function usernames(): array
    {
        if (Schema::hasTable('microsoft_accounts')) {
            $names = MicrosoftAccount::query()
                ->orderBy('username')
                ->pluck('username')
                ->map(fn (mixed $value): string => strtolower(trim((string) $value)))
                ->filter(fn (string $value): bool => filter_var($value, FILTER_VALIDATE_EMAIL) !== false)
                ->unique()
                ->values()
                ->all();

            if ($names !== []) {
                return $names;
            }
        }

        return collect(self::USERNAMES)->sort()->values()->all();
    }

    /**
     * @return array{username: string, mailbox: string, tenant_id: string, client_id: string, client_secret_id: string, client_secret: string, secret_saved: bool}|null
     */
    public static function credentials(string $username): ?array
    {
        $username = strtolower(trim($username));

        if ($username === '' || filter_var($username, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        if (Schema::hasTable('microsoft_accounts')) {
            $account = MicrosoftAccount::query()
                ->whereRaw('LOWER(username) = ?', [$username])
                ->first();

            if ($account instanceof MicrosoftAccount) {
                $secret = trim((string) $account->client_secret);

                return [
                    'username' => $username,
                    'mailbox' => strtolower(trim((string) ($account->mailbox ?: $username))),
                    'tenant_id' => trim((string) $account->tenant_id),
                    'client_id' => trim((string) $account->client_id),
                    'client_secret_id' => trim((string) $account->client_secret_id),
                    'client_secret' => $secret,
                    'secret_saved' => $secret !== '',
                ];
            }
        }

        $user = self::userFor($username);
        $source = filled($user?->microsoft_client_secret) ? $user : self::credentialOwner();
        $tenantId = trim((string) ($source?->microsoft_tenant_id ?: config('services.microsoft.tenant_id')));
        $clientId = trim((string) ($source?->microsoft_client_id ?: config('services.microsoft.client_id')));
        $secretId = trim((string) ($source?->microsoft_client_secret_id ?: config('services.microsoft.client_secret_id')));
        $secret = trim((string) ($source?->microsoft_client_secret ?: config('services.microsoft.client_secret')));
        $mailbox = strtolower(trim((string) ($user?->microsoft_mailbox ?: $username)));

        if ($tenantId === '' && $clientId === '' && $secretId === '' && $secret === '' && $user === null) {
            return null;
        }

        return [
            'username' => $username,
            'mailbox' => $mailbox,
            'tenant_id' => $tenantId,
            'client_id' => $clientId,
            'client_secret_id' => $secretId,
            'client_secret' => $secret,
            'secret_saved' => $secret !== '',
        ];
    }

    public static function savedSecret(?int $userId, string $username = ''): string
    {
        if ($userId) {
            $user = User::query()->find($userId);
            $secret = trim((string) ($user?->microsoft_client_secret ?? ''));

            if ($secret !== '') {
                return $secret;
            }
        }

        $found = $username !== '' ? self::credentials($username) : null;

        return trim((string) ($found['client_secret'] ?? config('services.microsoft.client_secret')));
    }

    private static function userFor(string $username): ?User
    {
        return User::query()
            ->where(function ($query) use ($username): void {
                $query->whereRaw('LOWER(email) = ?', [$username])
                    ->orWhereRaw('LOWER(COALESCE(microsoft_mailbox, \'\')) = ?', [$username]);
            })
            ->orderByRaw('CASE WHEN microsoft_client_secret IS NULL OR microsoft_client_secret = \'\' THEN 1 ELSE 0 END')
            ->first();
    }

    private static function credentialOwner(): ?User
    {
        return User::query()
            ->whereNotNull('microsoft_client_secret')
            ->where('microsoft_client_secret', '!=', '')
            ->orderBy('id')
            ->first();
    }
}
