<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MicrosoftAccountDirectory
{
    /**
     * @var list<string>
     */
    public const REQUIRED_SCOPES = [
        'Mail.Send',
        'Mail.Read',
        'User.Read.All',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function fetch(
        string $token,
        string $clientId,
        string $clientSecretId,
        string $mailbox,
    ): array {
        $roles = self::tokenRoles($token);
        $permissions = self::permissionRows($roles);
        $user = $mailbox !== '' ? self::userProfile($token, $mailbox) : self::emptyUser();
        $secret = self::secretExpiry($token, $clientId, $clientSecretId);
        $mailboxDetails = $mailbox !== '' ? self::mailboxDetails($token, $mailbox) : self::emptyMailbox();
        $mfa = $mailbox !== '' ? self::mfaStatus($token, $mailbox) : self::permissionField();
        $signIn = $user['last_sign_in_at'] ?? self::permissionField();

        if (($user['sign_in_permission_required'] ?? false) === true) {
            $signIn = self::permissionField();
        } elseif (filled($user['last_sign_in_at'] ?? null)) {
            $signIn = [
                'value' => $user['last_sign_in_at'],
                'status' => 'available',
            ];
        } elseif (($user['found'] ?? false) === true) {
            $signIn = [
                'value' => null,
                'status' => 'unavailable',
            ];
        }

        return [
            'display_name' => $user['display_name'],
            'job_title' => $user['job_title'],
            'account_enabled' => $user['account_enabled'],
            'account_status' => self::accountStatus($user['account_enabled']),
            'secret_expires_at' => $secret['expires_at'],
            'secret_expiry_status' => $secret['status'],
            'secret_days_remaining' => $secret['days_remaining'],
            'permissions' => $permissions,
            'permission_granted' => collect($permissions)
                ->whereIn('scope', self::REQUIRED_SCOPES)
                ->where('granted', true)
                ->count(),
            'permission_required' => count(self::REQUIRED_SCOPES),
            'unread_count' => $mailboxDetails['unread_count'],
            'mailbox_quota' => $mailboxDetails['quota'],
            'mailbox_used' => $mailboxDetails['used'],
            'mfa_status' => $mfa,
            'last_sign_in_at' => $signIn,
            'user_status' => $user['status'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function tokenRoles(string $token): array
    {
        $parts = explode('.', $token);

        if (count($parts) < 2) {
            return [];
        }

        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);

        if (! is_array($payload) || ! is_array($payload['roles'] ?? null)) {
            return [];
        }

        return collect($payload['roles'])
            ->filter(fn (mixed $role): bool => is_string($role) && trim($role) !== '')
            ->map(fn (string $role): string => trim($role))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $roles
     * @return list<array{scope: string, granted: bool}>
     */
    private static function permissionRows(array $roles): array
    {
        $granted = collect($roles)->map(fn (string $role): string => strtolower($role));
        $scopes = collect(self::REQUIRED_SCOPES)
            ->merge($roles)
            ->unique()
            ->values();

        return $scopes
            ->map(function (string $scope) use ($granted): array {
                $aliases = match ($scope) {
                    'User.Read.All' => ['user.read.all', 'user.read', 'directory.read.all'],
                    default => [strtolower($scope)],
                };

                return [
                    'scope' => $scope,
                    'granted' => $granted->intersect($aliases)->isNotEmpty(),
                ];
            })
            ->all();
    }

    /**
     * @return array{display_name: ?string, job_title: ?string, account_enabled: ?bool, last_sign_in_at: ?string, sign_in_permission_required: bool, found: bool, status: string}
     */
    private static function userProfile(string $token, string $mailbox): array
    {
        $response = self::graphGet(
            $token,
            'https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'?'.http_build_query([
                '$select' => 'displayName,jobTitle,accountEnabled,mail,signInActivity',
            ]),
        );

        if ($response instanceof Response && $response->status() === 403) {
            $response = self::graphGet(
                $token,
                'https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'?'.http_build_query([
                    '$select' => 'displayName,jobTitle,accountEnabled,mail',
                ]),
            );

            if ($response instanceof Response && $response->successful()) {
                return [
                    ...self::emptyUser(),
                    'display_name' => self::nullableString($response->json('displayName')),
                    'job_title' => self::nullableString($response->json('jobTitle')),
                    'account_enabled' => self::nullableBool($response->json('accountEnabled')),
                    'sign_in_permission_required' => true,
                    'found' => true,
                    'status' => 'available',
                ];
            }
        }

        if (! $response instanceof Response) {
            return [...self::emptyUser(), 'status' => 'unavailable'];
        }

        if ($response->status() === 403) {
            return [...self::emptyUser(), 'status' => 'permission_required'];
        }

        if ($response->failed()) {
            return [...self::emptyUser(), 'status' => 'unavailable'];
        }

        $signIn = $response->json('signInActivity.lastSignInDateTime');

        return [
            'display_name' => self::nullableString($response->json('displayName')),
            'job_title' => self::nullableString($response->json('jobTitle')),
            'account_enabled' => self::nullableBool($response->json('accountEnabled')),
            'last_sign_in_at' => self::nullableString($signIn),
            'sign_in_permission_required' => false,
            'found' => true,
            'status' => 'available',
        ];
    }

    /**
     * @return array{expires_at: ?string, status: string, days_remaining: ?int}
     */
    private static function secretExpiry(string $token, string $clientId, string $clientSecretId): array
    {
        if ($clientId === '') {
            return ['expires_at' => null, 'status' => 'unavailable', 'days_remaining' => null];
        }

        $response = self::graphGet(
            $token,
            'https://graph.microsoft.com/v1.0/applications?'.http_build_query([
                '$filter' => "appId eq '{$clientId}'",
                '$select' => 'id,appId,passwordCredentials',
            ]),
        );

        if (! $response instanceof Response) {
            return ['expires_at' => null, 'status' => 'unavailable', 'days_remaining' => null];
        }

        if ($response->status() === 403) {
            return ['expires_at' => null, 'status' => 'permission_required', 'days_remaining' => null];
        }

        if ($response->failed()) {
            return ['expires_at' => null, 'status' => 'unavailable', 'days_remaining' => null];
        }

        $credentials = collect($response->json('value.0.passwordCredentials') ?? []);
        $match = $clientSecretId !== ''
            ? $credentials->first(fn (mixed $row): bool => is_array($row) && strtolower((string) ($row['keyId'] ?? '')) === strtolower($clientSecretId))
            : null;
        $credential = is_array($match) ? $match : $credentials->sortByDesc('endDateTime')->first();
        $expiresAt = is_array($credential) ? self::nullableString($credential['endDateTime'] ?? null) : null;

        if ($expiresAt === null) {
            return ['expires_at' => null, 'status' => 'unavailable', 'days_remaining' => null];
        }

        $expires = strtotime($expiresAt);
        $days = $expires === false ? null : (int) floor(($expires - time()) / 86400);

        return [
            'expires_at' => $expiresAt,
            'status' => $days === null ? 'unavailable' : ($days < 0 ? 'expired' : ($days < 30 ? 'expiring' : 'valid')),
            'days_remaining' => $days,
        ];
    }

    /**
     * @return array{unread_count: array{value: mixed, status: string}, quota: array{value: mixed, status: string}, used: array{value: mixed, status: string}}
     */
    private static function mailboxDetails(string $token, string $mailbox): array
    {
        if (! (bool) config('services.microsoft.read_mail')) {
            return [
                'unread_count' => ['value' => null, 'status' => 'unavailable'],
                'quota' => ['value' => null, 'status' => 'unavailable'],
                'used' => ['value' => null, 'status' => 'unavailable'],
            ];
        }

        $response = self::graphGet(
            $token,
            'https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'/mailFolders/inbox?'.http_build_query([
                '$select' => 'unreadItemCount,totalItemCount,sizeInBytes',
            ]),
        );

        if (! $response instanceof Response) {
            return self::emptyMailbox('unavailable');
        }

        if ($response->status() === 403) {
            return self::emptyMailbox('permission_required');
        }

        if ($response->failed()) {
            return self::emptyMailbox('unavailable');
        }

        $usedBytes = $response->json('sizeInBytes');

        return [
            'unread_count' => [
                'value' => is_numeric($response->json('unreadItemCount')) ? (int) $response->json('unreadItemCount') : null,
                'status' => is_numeric($response->json('unreadItemCount')) ? 'available' : 'unavailable',
            ],
            'quota' => ['value' => null, 'status' => 'unavailable'],
            'used' => [
                'value' => is_numeric($usedBytes) ? (int) $usedBytes : null,
                'status' => is_numeric($usedBytes) ? 'available' : 'unavailable',
            ],
        ];
    }

    /**
     * @return array{value: mixed, status: string}
     */
    private static function mfaStatus(string $token, string $mailbox): array
    {
        $response = self::graphGet(
            $token,
            'https://graph.microsoft.com/v1.0/reports/authenticationMethods/userRegistrationDetails/'.rawurlencode($mailbox),
        );

        if ($response instanceof Response && $response->successful()) {
            $registered = $response->json('isMfaRegistered');

            if (is_bool($registered)) {
                return [
                    'value' => $registered ? 'Registered' : 'Not registered',
                    'status' => 'available',
                ];
            }
        }

        if ($response instanceof Response && $response->status() === 403) {
            $methods = self::graphGet(
                $token,
                'https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'/authentication/methods',
            );

            if ($methods instanceof Response && $methods->successful()) {
                $count = collect($methods->json('value') ?? [])->count();

                return [
                    'value' => $count > 1 ? 'Registered' : 'Not registered',
                    'status' => 'available',
                ];
            }

            return self::permissionField();
        }

        if (! $response instanceof Response || $response->failed()) {
            return ['value' => null, 'status' => $response instanceof Response && $response->status() === 403 ? 'permission_required' : 'unavailable'];
        }

        return ['value' => null, 'status' => 'unavailable'];
    }

    private static function graphGet(string $token, string $url): ?Response
    {
        try {
            return Http::withToken($token)
                ->acceptJson()
                ->timeout(max(2, (int) config('services.microsoft.request_timeout', 20)))
                ->connectTimeout(max(2, (int) config('services.microsoft.connect_timeout', 10)))
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }
    }

    private static function accountStatus(?bool $enabled): string
    {
        return match ($enabled) {
            true => 'active',
            false => 'disabled',
            default => 'unknown',
        };
    }

    /**
     * @return array{display_name: null, job_title: null, account_enabled: null, last_sign_in_at: null, sign_in_permission_required: bool, found: bool, status: string}
     */
    private static function emptyUser(): array
    {
        return [
            'display_name' => null,
            'job_title' => null,
            'account_enabled' => null,
            'last_sign_in_at' => null,
            'sign_in_permission_required' => false,
            'found' => false,
            'status' => 'unavailable',
        ];
    }

    /**
     * @return array{unread_count: array{value: mixed, status: string}, quota: array{value: mixed, status: string}, used: array{value: mixed, status: string}}
     */
    private static function emptyMailbox(string $status = 'unavailable'): array
    {
        return [
            'unread_count' => ['value' => null, 'status' => $status],
            'quota' => ['value' => null, 'status' => $status],
            'used' => ['value' => null, 'status' => $status],
        ];
    }

    /**
     * @return array{value: null, status: string}
     */
    private static function permissionField(): array
    {
        return ['value' => null, 'status' => 'permission_required'];
    }

    private static function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value !== '' ? $value : null;
    }

    private static function nullableBool(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }
}
