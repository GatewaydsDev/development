<?php

namespace App\Support;

use Twilio\Rest\Client;

class TwilioConfig
{
    public static function sid(): string
    {
        return self::string('sid');
    }

    public static function token(): string
    {
        return self::string('token');
    }

    public static function apiKeySid(): string
    {
        return self::string('api_key_sid');
    }

    public static function apiKeySecret(): string
    {
        return self::string('api_key_secret');
    }

    public static function from(): string
    {
        return self::string('from');
    }

    public static function messagingServiceSid(): string
    {
        return self::string('messaging_service_sid');
    }

    public static function statusCallbackUrl(): string
    {
        return self::string('status_callback_url');
    }

    public static function hasAccountSid(): bool
    {
        return self::sid() !== '';
    }

    public static function hasAuthToken(): bool
    {
        return self::token() !== '';
    }

    public static function hasApiKey(): bool
    {
        return self::apiKeySid() !== '' && self::apiKeySecret() !== '';
    }

    public static function hasCredentials(): bool
    {
        return self::hasAccountSid() && (self::hasAuthToken() || self::hasApiKey());
    }

    public static function hasFrom(): bool
    {
        return self::from() !== '';
    }

    public static function hasMessagingService(): bool
    {
        return self::messagingServiceSid() !== '';
    }

    public static function hasSender(): bool
    {
        return self::hasMessagingService() || self::hasFrom();
    }

    public static function configured(): bool
    {
        return self::hasCredentials() && self::hasSender();
    }

    /**
     * Non-secret flags for logs and the 2FA send trace.
     *
     * @return array{
     *     missing_account_sid: bool,
     *     missing_auth_token: bool,
     *     missing_messaging_service_or_from: bool,
     *     has_sid: bool,
     *     has_token: bool,
     *     has_api_key: bool,
     *     has_from: bool,
     *     has_messaging_service: bool
     * }
     */
    public static function diagnostics(): array
    {
        return [
            'missing_account_sid' => ! self::hasAccountSid(),
            'missing_auth_token' => ! self::hasAuthToken() && ! self::hasApiKey(),
            'missing_messaging_service_or_from' => ! self::hasSender(),
            'has_sid' => self::hasAccountSid(),
            'has_token' => self::hasAuthToken(),
            'has_api_key' => self::hasApiKey(),
            'has_from' => self::hasFrom(),
            'has_messaging_service' => self::hasMessagingService(),
        ];
    }

    public static function client(): Client
    {
        if (self::hasAuthToken()) {
            return new Client(self::sid(), self::token());
        }

        return new Client(self::apiKeySid(), self::apiKeySecret(), self::sid());
    }

    private static function string(string $key): string
    {
        return trim((string) config('services.twilio.'.$key));
    }
}
