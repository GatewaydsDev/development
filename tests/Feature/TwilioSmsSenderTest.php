<?php

use App\Exceptions\TwoFactorDeliveryException;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TwilioSmsSender;
use App\Support\SmsSendTrace;
use App\Support\TwilioConfig;
use Illuminate\Support\Facades\RateLimiter;
use Twilio\Rest\Client;

beforeEach(function () {
    RateLimiter::clear('two-factor-otp-ip:127.0.0.1');
    RateLimiter::clear('two-factor-otp-phone:+15705550199');
});

function twilioSenderConfig(array $overrides = []): void
{
    config(array_merge([
        'services.twilio.sid' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'services.twilio.token' => 'twilio-test-token',
        'services.twilio.api_key_sid' => '',
        'services.twilio.api_key_secret' => '',
        'services.twilio.from' => '+15705550100',
        'services.twilio.messaging_service_sid' => '',
        'services.twilio.status_callback_url' => 'https://gateway-ds.com/webhooks/twilio',
    ], $overrides));
}

function fakeTwilioSender(): TwilioSmsSender
{
    return new class extends TwilioSmsSender
    {
        /** @var list<array{to: string, payload: array<string, string>}> */
        public array $sent = [];

        protected function createMessage(Client $client, string $to, array $payload): object
        {
            $this->sent[] = ['to' => $to, 'payload' => $payload];

            return (object) ['sid' => 'SMaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'];
        }
    };
}

test('an unconfigured sms sender fails closed outside local and testing', function () {
    $this->app['env'] = 'production';

    expect(fn () => (new LogSmsSender)->send('+15705550199', 'Gateway Door Systems LLC sign-in code: 123456.', true))
        ->toThrow(TwoFactorDeliveryException::class, 'Text messages are not set up yet. Use email, or ask an administrator to finish the SMS sender.');
});

test('twilio sms sender can send a sign-in code with a from number', function () {
    twilioSenderConfig();
    $sender = fakeTwilioSender();

    $sender->send('+15705550199', 'Gateway Door Systems LLC sign-in code: 123456.', true);

    $trace = (string) app(SmsSendTrace::class)->text();

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0]['to'])->toBe('+15705550199')
        ->and($sender->sent[0]['payload']['from'])->toBe('+15705550100')
        ->and($sender->sent[0]['payload'])->not->toHaveKey('messagingServiceSid')
        ->and($trace)->toContain('Connecting to Twilio.')
        ->and($trace)->toContain('Twilio accepted the message')
        ->and($trace)->not->toContain('twilio-test-token')
        ->and($trace)->not->toContain('123456');
});

test('twilio sms sender prefers the messaging service for sign-in codes', function () {
    twilioSenderConfig([
        'services.twilio.messaging_service_sid' => 'MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    ]);
    $sender = fakeTwilioSender();

    $sender->send('+15705550199', 'Gateway Door Systems LLC sign-in code: 123456.', true);

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0]['payload']['messagingServiceSid'])->toBe('MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx')
        ->and($sender->sent[0]['payload'])->not->toHaveKey('from');
});

test('twilio sms sender fails closed when neither from nor messaging service is set', function () {
    twilioSenderConfig([
        'services.twilio.from' => '',
        'services.twilio.messaging_service_sid' => '',
    ]);

    expect(fn () => fakeTwilioSender()->send('+15705550199', 'Gateway Door Systems LLC sign-in code: 123456.', true))
        ->toThrow(TwoFactorDeliveryException::class, 'Text messages are not set up yet. Use email, or ask an administrator to finish the SMS sender.');
});

test('sms sender resolution uses config and ignores company settings', function () {
    $this->app['env'] = 'production';
    twilioSenderConfig([
        'services.twilio.from' => '',
        'services.twilio.messaging_service_sid' => '',
        'services.twilio.sid' => '',
        'services.twilio.token' => '',
    ]);

    expect(app(SmsSender::class))->toBeInstanceOf(LogSmsSender::class);

    twilioSenderConfig();

    expect(app(SmsSender::class))->toBeInstanceOf(TwilioSmsSender::class);

    twilioSenderConfig([
        'services.twilio.from' => '',
        'services.twilio.messaging_service_sid' => 'MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    ]);

    expect(app(SmsSender::class))->toBeInstanceOf(TwilioSmsSender::class);

    twilioSenderConfig([
        'services.twilio.token' => '',
        'services.twilio.api_key_sid' => 'SKxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'services.twilio.api_key_secret' => 'twilio-test-api-secret',
        'services.twilio.from' => '',
        'services.twilio.messaging_service_sid' => 'MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    ]);

    expect(app(SmsSender::class))->toBeInstanceOf(TwilioSmsSender::class);
});

test('twilio sms sender uses the messaging service for ordinary texts too', function () {
    twilioSenderConfig([
        'services.twilio.messaging_service_sid' => 'MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    ]);
    $sender = fakeTwilioSender();

    $sender->send('+15705550199', 'Gateway Door Systems LLC notice.');

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0]['payload']['messagingServiceSid'])->toBe('MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx')
        ->and($sender->sent[0]['payload'])->not->toHaveKey('from');
});

test('twilio diagnostics name the missing account sid and auth token', function () {
    twilioSenderConfig([
        'services.twilio.sid' => '',
        'services.twilio.token' => '',
        'services.twilio.from' => '',
        'services.twilio.messaging_service_sid' => 'MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    ]);

    expect(TwilioConfig::configured())->toBeFalse()
        ->and(TwilioConfig::diagnostics())->toMatchArray([
            'missing_account_sid' => true,
            'missing_auth_token' => true,
            'missing_messaging_service_or_from' => false,
            'has_messaging_service' => true,
        ]);
});
