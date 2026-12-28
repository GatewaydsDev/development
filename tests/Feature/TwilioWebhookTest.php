<?php

use App\Exceptions\TwoFactorDeliveryException;
use App\Models\SmsSuppression;
use App\Models\UserActivity;
use App\Services\Sms\LogSmsSender;
use Twilio\Security\RequestValidator;

function twilioSignature(string $url, array $params): string
{
    return (new RequestValidator('twilio-test-token'))->computeSignature($url, $params);
}

test('a twilio webhook without a valid signature is refused', function () {
    config(['services.twilio.token' => 'twilio-test-token']);

    $this->post(route('twilio.webhook'), [
        'From' => '+15551234567',
        'Body' => 'STOP',
    ])->assertForbidden();

    expect(SmsSuppression::query()->count())->toBe(0);
});

test('stop help and delivery status are logged without the full phone number', function () {
    config(['services.twilio.token' => 'twilio-test-token']);
    $sid = 'SMaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    $params = [
        'Body' => 'STOP',
        'From' => '+15551234567',
        'MessageSid' => $sid,
    ];
    $url = route('twilio.webhook');

    $this->post($url, $params, [
        'X-Twilio-Signature' => twilioSignature($url, $params),
    ])->assertNoContent();

    $activity = UserActivity::query()->where('action', 'sms opt out')->first();

    expect($activity)->not->toBeNull()
        ->and($activity->description)->toContain('***-***-4567')
        ->and($activity->description)->not->toContain('5551234567')
        ->and($activity->metadata['phone_mask'])->toBe('***-***-4567')
        ->and($activity->metadata['message_sid'])->toBe($sid)
        ->and(json_encode($activity->metadata))->not->toContain('+15551234567')
        ->and(SmsSuppression::blocked('+15551234567'))->toBeTrue();

    expect(fn () => (new LogSmsSender)->send('+15551234567', 'hello'))
        ->toThrow(TwoFactorDeliveryException::class);

    $help = [
        'Body' => 'HELP',
        'From' => '+15551234567',
        'MessageSid' => $sid,
    ];

    $this->post($url, $help, [
        'X-Twilio-Signature' => twilioSignature($url, $help),
    ])->assertNoContent();

    expect(UserActivity::query()->where('action', 'sms help')->exists())->toBeTrue();

    $status = [
        'From' => '+15551234567',
        'MessageSid' => $sid,
        'MessageStatus' => 'delivered',
    ];

    $this->post($url, $status, [
        'X-Twilio-Signature' => twilioSignature($url, $status),
    ])->assertNoContent();

    $statusLog = UserActivity::query()->where('action', 'sms status')->first();

    expect($statusLog)->not->toBeNull()
        ->and($statusLog->metadata['status'])->toBe('delivered')
        ->and(json_encode($statusLog->metadata))->not->toContain('+15551234567');

    $start = [
        'From' => '+15551234567',
        'OptOutType' => 'START',
        'MessageSid' => $sid,
    ];

    $this->post($url, $start, [
        'X-Twilio-Signature' => twilioSignature($url, $start),
    ])->assertNoContent();

    expect(SmsSuppression::blocked('+15551234567'))->toBeFalse();
});

test('the public sms test route is gone', function () {
    $this->get('/send-sms')->assertNotFound();
});

test('the twilio status webhook accepts a signed post without a csrf token', function () {
    config(['services.twilio.token' => 'twilio-test-token']);
    $params = [
        'From' => '+15551234567',
        'MessageSid' => 'SMbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
        'MessageStatus' => 'undelivered',
        'ErrorCode' => '30034',
    ];
    $url = route('twilio.webhook.status');

    $this->post($url, $params, [
        'X-Twilio-Signature' => twilioSignature($url, $params),
    ])->assertNoContent();

    $statusLog = UserActivity::query()->where('action', 'sms status')->latest('id')->first();

    expect($statusLog)->not->toBeNull()
        ->and($statusLog->metadata['message_sid'])->toBe('SMbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb')
        ->and($statusLog->metadata['message_status'])->toBe('undelivered')
        ->and($statusLog->metadata['error_code'])->toBe('30034');
});
