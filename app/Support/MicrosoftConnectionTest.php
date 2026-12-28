<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MicrosoftConnectionTest
{
    /**
     * @return array{ok: bool, message: string}
     */
    public static function run(string $tenantId, string $clientId, string $clientSecret, string $mailbox = ''): array
    {
        $result = self::connect($tenantId, $clientId, $clientSecret, $mailbox);

        return [
            'ok' => $result['ok'],
            'message' => $result['message'],
        ];
    }

    /**
     * @return array{ok: bool, message: string, metadata: array<string, mixed>}
     */
    public static function inspect(
        string $tenantId,
        string $clientId,
        string $clientSecret,
        string $mailbox = '',
        string $clientSecretId = '',
    ): array {
        $result = self::connect($tenantId, $clientId, $clientSecret, $mailbox);
        $metadata = [];

        if (($result['token'] ?? '') !== '') {
            $metadata = MicrosoftAccountDirectory::fetch(
                $result['token'],
                trim($clientId),
                trim($clientSecretId),
                strtolower(trim($mailbox)),
            );
        }

        return [
            'ok' => $result['ok'],
            'message' => $result['message'],
            'metadata' => $metadata,
        ];
    }

    /**
     * @return array{ok: bool, message: string, token: string}
     */
    private static function connect(string $tenantId, string $clientId, string $clientSecret, string $mailbox = ''): array
    {
        $tenantId = trim($tenantId);
        $clientId = trim($clientId);
        $clientSecret = trim($clientSecret);
        $mailbox = strtolower(trim($mailbox));

        if ($tenantId === '' || $clientId === '' || $clientSecret === '') {
            return [
                'ok' => false,
                'message' => 'Enter the tenant ID, application ID, and secret value before testing.',
                'token' => '',
            ];
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $clientSecret) === 1) {
            return [
                'ok' => false,
                'message' => 'Enter the Microsoft secret Value. The Secret ID belongs in its own field.',
                'token' => '',
            ];
        }

        try {
            $tokenResponse = Http::asForm()
                ->acceptJson()
                ->timeout(max(2, (int) config('services.microsoft.request_timeout', 20)))
                ->connectTimeout(max(2, (int) config('services.microsoft.connect_timeout', 10)))
                ->post(
                    'https://login.microsoftonline.com/'.$tenantId.'/oauth2/v2.0/token',
                    [
                        'client_id' => $clientId,
                        'client_secret' => $clientSecret,
                        'scope' => 'https://graph.microsoft.com/.default',
                        'grant_type' => 'client_credentials',
                    ],
                );
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'message' => 'Microsoft 365 could not be reached.',
                'token' => '',
            ];
        }

        if ($tokenResponse->failed()) {
            return [
                'ok' => false,
                'message' => 'Microsoft 365 rejected the application credentials.',
                'token' => '',
            ];
        }

        $token = trim((string) $tokenResponse->json('access_token'));

        if ($token === '') {
            return [
                'ok' => false,
                'message' => 'Microsoft 365 did not return an access token.',
                'token' => '',
            ];
        }

        if ($mailbox === '' || filter_var($mailbox, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'ok' => true,
                'message' => 'Microsoft 365 accepted the application credentials.',
                'token' => $token,
            ];
        }

        try {
            $mailboxResponse = Http::withToken($token)
                ->acceptJson()
                ->timeout(max(2, (int) config('services.microsoft.request_timeout', 20)))
                ->connectTimeout(max(2, (int) config('services.microsoft.connect_timeout', 10)))
                ->get('https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox).'/mailFolders/inbox', [
                    '$select' => 'id,displayName',
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'message' => 'Microsoft 365 accepted the credentials, but the mailbox could not be reached.',
                'token' => $token,
            ];
        }

        if ($mailboxResponse->failed()) {
            return [
                'ok' => false,
                'message' => 'Microsoft 365 accepted the credentials, but this mailbox could not be opened.',
                'token' => $token,
            ];
        }

        return [
            'ok' => true,
            'message' => 'Microsoft 365 connection succeeded for '.$mailbox.'.',
            'token' => $token,
        ];
    }
}
