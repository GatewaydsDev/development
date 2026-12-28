<?php

use App\Support\MailSandbox;

test('synthetic fixture domains are recognized', function () {
    expect(MailSandbox::isSynthetic('nobody@example.com'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('nobody@example.org'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('nobody@example.net'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('overlay@sink.test'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('user@mail.invalid'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('user@localhost'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('user@example.company.test'))->toBeTrue()
        ->and(MailSandbox::isSynthetic('sales@gateway-ds.com'))->toBeFalse();
});

test('sandbox drops synthetic recipients when no sink is configured', function () {
    config([
        'mail.sandbox_only' => true,
        'mail.sandbox_sink' => '',
    ]);

    expect(MailSandbox::deliverable(['buyer@example.com', 'sales@gateway-ds.com']))
        ->toBe(['sales@gateway-ds.com']);
});

test('sandbox redirects synthetic recipients to the configured sink', function () {
    config([
        'mail.sandbox_only' => true,
        'mail.sandbox_sink' => 'sink@gateway-ds.com',
    ]);

    expect(MailSandbox::deliverable(['buyer@example.com']))
        ->toBe(['sink@gateway-ds.com']);
});
