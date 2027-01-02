<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
        'webhook_token' => env('POSTMARK_WEBHOOK_TOKEN'),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY', env('RESEND_KEY')),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Your own model, reached through an OpenAI-compatible chat address.
    | A model on this server can use http://127.0.0.1:11434/v1 and a blank key.
    */
    'ai' => [
        'base_url' => env('AI_BASE_URL'),
        'key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL'),
        'search_model' => env('AI_SEARCH_MODEL', env('AI_MODEL')),
        'search_timeout' => (int) env('AI_SEARCH_TIMEOUT', 12),
        'chat_model' => env('AI_CHAT_MODEL', env('AI_MODEL')),
        'chat_timeout' => (int) env('AI_CHAT_TIMEOUT', 25),
        'vision_model' => env('AI_VISION_MODEL', env('AI_MODEL')),
        'vision_timeout' => (int) env('AI_VISION_TIMEOUT', 90),
    ],

    'twilio' => [
        'sid' => (static function (): ?string {
            foreach (['TWILIO_SID', 'TWILIO_ACCOUNT_SID'] as $key) {
                $value = env($key);
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }

            return null;
        })(),
        'token' => (static function (): ?string {
            foreach (['TWILIO_AUTH_TOKEN', 'TWILIO_TOKEN'] as $key) {
                $value = env($key);
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }

            return null;
        })(),
        'api_key_sid' => env('TWILIO_API_KEY_SID'),
        'api_key_secret' => env('TWILIO_API_KEY_SECRET'),
        'from' => env('TWILIO_FROM'),
        'to' => env('TWILIO_TO'),
        'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
        'status_callback_url' => env('TWILIO_STATUS_CALLBACK_URL'),
    ],

    'microsoft' => [
        'tenant_id' => env('MICROSOFT_TENANT_ID'),
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET', env('Entra_ID')),
        'client_secret_id' => env('MICROSOFT_CLIENT_SECRET_ID', env('Entra_SECRET_ID')),
        'mail_from' => env('MICROSOFT_MAIL_FROM', 'sales@gateway-ds.com'),
        'notification_from' => env('MICROSOFT_NOTIFICATION_FROM', 'notifications@gateway-ds.com'),
        'two_factor_mail_from' => env('MICROSOFT_TWO_FACTOR_FROM', ''),
        'two_factor_mail_from_name' => env('MICROSOFT_TWO_FACTOR_FROM_NAME', 'GDS 2 Factor'),
        'request_timeout' => (int) env('MICROSOFT_REQUEST_TIMEOUT', 20),
        'connect_timeout' => (int) env('MICROSOFT_CONNECT_TIMEOUT', 10),
        'monitor_request_timeout' => (int) env('MICROSOFT_MONITOR_REQUEST_TIMEOUT', 3),
        'monitor_connect_timeout' => (int) env('MICROSOFT_MONITOR_CONNECT_TIMEOUT', 1),
        'circuit_breaker_seconds' => (int) env('MICROSOFT_CIRCUIT_BREAKER_SECONDS', 60),
        'dashboard_request_timeout' => (int) env('MICROSOFT_DASHBOARD_REQUEST_TIMEOUT', 4),
        'dashboard_connect_timeout' => (int) env('MICROSOFT_DASHBOARD_CONNECT_TIMEOUT', 2),
        'mail_from_name' => env(
            'MICROSOFT_MAIL_FROM_NAME',
            'Gateway Door Systems'
        ),
        'mail_username' => env(
            'MICROSOFT_MAIL_USERNAME',
            env('MICROSOFT_MAIL_FROM', 'sales@gateway-ds.com')
        ),
        'mail_password' => env('MICROSOFT_MAIL_PASSWORD'),
        'mail_host' => env('MICROSOFT_MAIL_HOST', 'smtp.office365.com'),
        'mail_port' => env('MICROSOFT_MAIL_PORT', 587),
        // Listing and opening mail calls Microsoft 365 only in production.
        'read_mail' => env('MICROSOFT_READ_MAIL') === null
            ? env('APP_ENV') === 'production'
            : filter_var(env('MICROSOFT_READ_MAIL'), FILTER_VALIDATE_BOOL),
    ],

    'robot_challenge' => env('ROBOT_CHALLENGE', true),

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'geoapify' => [
        'key' => env('GEOAPIFY_API_KEY', env('GEOAPIFY_KEY')),
        'timeout' => (int) env('GEOAPIFY_TIMEOUT', 6),
        'cache_seconds' => (int) env('GEOAPIFY_CACHE_SECONDS', 600),
    ],

    'sam_gov' => [
        'url' => env('SAM_GOV_API_URL', 'https://api.sam.gov/opportunities/v2/search'),
        'description_url' => env('SAM_GOV_DESCRIPTION_URL', 'https://api.sam.gov/prod/opportunities/v1/noticedesc'),
        'api_key' => env('SAM_GOV_API_KEY'),
        'timeout' => (int) env('SAM_GOV_TIMEOUT', 30),
        'retry_times' => (int) env('SAM_GOV_RETRY_TIMES', 3),
        'retry_sleep_ms' => (int) env('SAM_GOV_RETRY_SLEEP_MS', 500),
        'sync_page_delay_ms' => (int) env('SAM_GOV_SYNC_DELAY_MS', 1000),
        'sync_max_pages' => (int) env('SAM_GOV_SYNC_MAX_PAGES', 50),
        'daily_sync_days' => (int) env('SAM_GOV_DAILY_SYNC_DAYS', 7),
    ],

];
