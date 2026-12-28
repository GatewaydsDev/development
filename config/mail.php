<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', env('APP_ENV') === 'production' ? 'smtp' : 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID', 'outbound'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
        ],

        'microsoft' => [
            'transport' => 'smtp',
            'host' => env('MICROSOFT_MAIL_HOST', 'smtp.office365.com'),
            'port' => env('MICROSOFT_MAIL_PORT', 587),
            'encryption' => env('MICROSOFT_MAIL_ENCRYPTION', 'tls'),
            'username' => env('MICROSOFT_MAIL_USERNAME', env('MICROSOFT_MAIL_FROM', 'sales@gateway-ds.com')),
            'password' => env('MICROSOFT_MAIL_PASSWORD'),
            'timeout' => 30,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'noreply@sink.test'),
        'name' => env('MAIL_FROM_NAME', 'Gateway Door Systems'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Non-production sandbox
    |--------------------------------------------------------------------------
    |
    | Local, staging, and tests keep synthetic recipients off Microsoft 365.
    | Production leaves this off unless MAIL_SANDBOX_ONLY is set.
    |
    */

    'sandbox_only' => env('MAIL_SANDBOX_ONLY') === null
        ? env('APP_ENV', 'production') !== 'production'
        : filter_var(env('MAIL_SANDBOX_ONLY'), FILTER_VALIDATE_BOOL),

    'sandbox_sink' => env('MAIL_SANDBOX_SINK', ''),

    'fixtures' => [
        'domain' => env('MAIL_FIXTURE_DOMAIN', 'sink.test'),
        'recipient' => env('MAIL_FIXTURE_RECIPIENT', 'noreply@sink.test'),
        'admin' => env('MAIL_FIXTURE_ADMIN', 'admin@sink.test'),
        'admin_mailbox' => env('MAIL_FIXTURE_ADMIN_MAILBOX', 'admin-mailbox@sink.test'),
    ],

];
