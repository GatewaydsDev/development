<?php

use Illuminate\Support\Env;

function twilioServicesConfig(): array
{
    return require config_path('services.php');
}

function withTwilioEnv(array $values, callable $callback): mixed
{
    $keys = [
        'TWILIO_SID',
        'TWILIO_ACCOUNT_SID',
        'TWILIO_AUTH_TOKEN',
        'TWILIO_TOKEN',
        'TWILIO_API_KEY_SID',
        'TWILIO_API_KEY_SECRET',
        'TWILIO_FROM',
        'TWILIO_MESSAGING_SERVICE_SID',
    ];
    $repository = Env::getRepository();
    $previous = [];

    foreach ($keys as $key) {
        $previous[$key] = $repository->get($key);
        $repository->clear($key);
    }

    foreach ($values as $key => $value) {
        $repository->set($key, $value);
    }

    try {
        return $callback();
    } finally {
        foreach ($previous as $key => $value) {
            $repository->clear($key);

            if (is_string($value)) {
                $repository->set($key, $value);
            }
        }
    }
}

test('twilio config accepts the account sid and auth token aliases', function () {
    $config = withTwilioEnv([
        'TWILIO_SID' => '',
        'TWILIO_ACCOUNT_SID' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'TWILIO_AUTH_TOKEN' => '',
        'TWILIO_TOKEN' => 'legacy-twilio-token',
        'TWILIO_MESSAGING_SERVICE_SID' => 'MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'TWILIO_FROM' => '',
    ], fn () => twilioServicesConfig());

    expect($config['twilio']['sid'])->toBe('ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx')
        ->and($config['twilio']['token'])->toBe('legacy-twilio-token')
        ->and($config['twilio']['messaging_service_sid'])->toBe('MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx');
});

test('twilio config prefers the standard account sid and auth token keys', function () {
    $config = withTwilioEnv([
        'TWILIO_SID' => 'ACyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyy',
        'TWILIO_ACCOUNT_SID' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'TWILIO_AUTH_TOKEN' => 'standard-twilio-token',
        'TWILIO_TOKEN' => 'legacy-twilio-token',
    ], fn () => twilioServicesConfig());

    expect($config['twilio']['sid'])->toBe('ACyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyy')
        ->and($config['twilio']['token'])->toBe('standard-twilio-token');
});
