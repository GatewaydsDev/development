<?php

use App\Exceptions\MicrosoftGraphException;
use App\Services\MicrosoftGraphMailService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config([
        'services.microsoft.tenant_id' => 'tenant-id',
        'services.microsoft.client_id' => 'client-id',
        'services.microsoft.client_secret' => 'client-secret',
        'services.microsoft.mail_from' => 'sales@gateway-ds.com',
        'mail.sandbox_only' => true,
        'mail.sandbox_sink' => '',
    ]);
});

test('graph does not send synthetic recipients while the sandbox is on', function () {
    Http::fake();

    app(MicrosoftGraphMailService::class)->send(
        'buyer@example.com',
        'Quote ready',
        '<p>The quote is attached.</p>',
    );

    Http::assertNothingSent();
});

test('graph redirects a synthetic recipient to the configured sink', function () {
    config(['mail.sandbox_sink' => 'sink@gateway-ds.com']);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ], 200);
        }

        return Http::response('', 202);
    });

    app(MicrosoftGraphMailService::class)->send(
        'buyer@example.com',
        'Quote ready',
        '<p>The quote is attached.</p>',
    );

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/sendMail')) {
            return false;
        }

        return ($request->data()['message']['toRecipients'][0]['emailAddress']['address'] ?? null) === 'sink@gateway-ds.com';
    });
});

test('graph still sends a real recipient while the sandbox is on', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ], 200);
        }

        return Http::response('', 202);
    });

    app(MicrosoftGraphMailService::class)->send(
        'sales@gateway-ds.com',
        'Quote ready',
        '<p>The quote is attached.</p>',
    );

    Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMail'));
});

test('laravel mail cancels synthetic recipients while the sandbox is on', function () {
    Mail::raw('Fixture letter', function ($message): void {
        $message->to('buyer@example.com')->subject('Fixture');
    });

    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0);
});

test('production rejects a graph sender that is not configured', function () {
    $this->app['env'] = 'production';
    config(['mail.sandbox_only' => false]);

    Http::fake();

    app(MicrosoftGraphMailService::class)->sendFromMailbox(
        'unconfigured-sender@gateway-ds.com',
        'sales@gateway-ds.com',
        'Notice',
        '<p>Hello</p>',
    );
})->throws(MicrosoftGraphException::class, 'not configured for outbound mail');
