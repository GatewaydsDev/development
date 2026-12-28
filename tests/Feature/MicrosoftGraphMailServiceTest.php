<?php

use App\Exceptions\MicrosoftGraphException;
use App\Models\MicrosoftAccount;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\MicrosoftGraphMailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    config([
        'services.microsoft.tenant_id' => 'tenant-id',
        'services.microsoft.client_id' => 'client-id',
        'services.microsoft.client_secret' => 'client-secret',
        'services.microsoft.mail_from' => 'sales@gateway-ds.com',
        'services.microsoft.mail_from_name' => 'Gateway Door Systems',
    ]);

    MicrosoftAccount::query()->update([
        'tenant_id' => null,
        'client_id' => null,
        'client_secret_id' => null,
        'client_secret' => null,
    ]);
});

test('microsoft graph mail service sends html mail through azure', function () {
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
        'buyer@example.com',
    );

    Http::assertSent(function ($request) {
        return $request->url() === 'https://login.microsoftonline.com/tenant-id/oauth2/v2.0/token'
            && $request['client_id'] === 'client-id'
            && $request['client_secret'] === 'client-secret'
            && $request['grant_type'] === 'client_credentials';
    });

    Http::assertSent(function ($request) {
        $payload = $request->data();
        $message = $payload['message'] ?? null;

        $path = rawurldecode((string) (parse_url($request->url(), PHP_URL_PATH) ?? ''));

        return $request->method() === 'POST'
            && str_ends_with($path, '/users/sales@gateway-ds.com/sendMail')
            && $request->hasHeader('Authorization', 'Bearer graph-token')
            && $payload['saveToSentItems'] === true
            && is_array($message)
            && $message['subject'] === 'Quote ready'
            && str_contains($message['body']['content'], '<p>The quote is attached.</p>')
            && str_contains($message['body']['content'], '<!DOCTYPE html>')
            && $message['toRecipients'][0]['emailAddress']['address'] === 'sales@gateway-ds.com'
            && $message['replyTo'][0]['emailAddress']['address'] === 'buyer@example.com';
    });
});

test('outbound mail keeps a readable logo and replies to the sending mailbox', function () {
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
        'buyer@gateway-ds.com',
        'Project update',
        '<p style="display:none">Hidden offer</p><img src="/images/Gateway_Door_Systems_Logo.png"><p>The opening is ready.</p>',
    );

    Http::assertSent(function ($request) {
        $path = rawurldecode((string) (parse_url($request->url(), PHP_URL_PATH) ?? ''));

        if ($request->method() !== 'POST' || ! str_ends_with($path, '/sendMail')) {
            return false;
        }

        $message = $request->data()['message'];
        $content = $message['body']['content'];

        return $message['replyTo'][0]['emailAddress']['address'] === 'sales@gateway-ds.com'
            && ! isset($message['attachments'])
            && str_contains($content, 'The opening is ready.')
            && str_contains($content, 'charset=utf-8')
            && str_contains($content, 'alt="Gateway Door Systems"')
            && str_contains($content, 'Gateway_Door_Systems_Logo.png')
            && ! str_contains($content, 'display:none');
    });
});

test('microsoft graph mail service requires azure app credentials', function () {
    config([
        'services.microsoft.tenant_id' => '',
        'services.microsoft.client_id' => '',
        'services.microsoft.client_secret' => '',
    ]);

    app(MicrosoftGraphMailService::class)->send(
        'sales@gateway-ds.com',
        'Quote ready',
        '<p>Hello</p>',
    );
})->throws(RuntimeException::class, 'MICROSOFT_TENANT_ID');

test('microsoft graph mail service surfaces azure errors', function () {
    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response([
            'error' => 'unauthorized_client',
            'error_description' => 'AADSTS700016: Application was not found in the directory.',
        ], 400),
    ]);

    app(MicrosoftGraphMailService::class)->send(
        'sales@gateway-ds.com',
        'Quote ready',
        '<p>Hello</p>',
    );
})->throws(RuntimeException::class, 'AADSTS700016');

test('microsoft graph tokens are cached and refreshed after they are rejected', function () {
    Http::fake([
        'https://login.microsoftonline.com/*' => Http::sequence()
            ->push(['access_token' => 'first-token', 'expires_in' => 3600])
            ->push(['access_token' => 'second-token', 'expires_in' => 3600]),
        'https://graph.microsoft.com/*' => Http::sequence()
            ->push(['value' => []], 200)
            ->push(['value' => []], 200)
            ->push(['error' => ['code' => 'InvalidAuthenticationToken']], 401)
            ->push(['value' => []], 200),
    ]);

    $mail = app(MicrosoftGraphMailService::class);
    $mail->listFolder('sales@gateway-ds.com', 'inbox');
    $mail->listFolder('sales@gateway-ds.com', 'sent');

    $tokenRequests = collect(Http::recorded())
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'oauth2/v2.0/token'))
        ->count();

    expect($tokenRequests)->toBe(1);

    $mail->listFolder('sales@gateway-ds.com', 'inbox');

    $tokenRequests = collect(Http::recorded())
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'oauth2/v2.0/token'))
        ->count();

    expect($tokenRequests)->toBe(2);

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer second-token'));
});

test('mailbox read status filters are sent to microsoft graph', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ]);
        }

        return Http::response(['value' => []]);
    });

    $mail = app(MicrosoftGraphMailService::class);
    $mail->listFolder('sales@gateway-ds.com', 'inbox', status: 'unread');
    $mail->listFolder('sales@gateway-ds.com', 'inbox', status: 'read');
    $mail->listFolder('sales@gateway-ds.com', 'sent', status: 'unread');

    $filters = collect(Http::recorded())
        ->map(function (array $pair): ?string {
            if (! str_contains($pair[0]->url(), 'graph.microsoft.com')) {
                return null;
            }

            parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

            return $query['$filter'] ?? null;
        })
        ->filter()
        ->values();

    expect($filters)->toHaveCount(2)
        ->and($filters[0])->toContain('isRead eq false')
        ->and($filters[1])->toContain('isRead eq true');
});

test('all inbox messages can be marked read through microsoft graph', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ]);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/mailFolders/inbox')) {
            return Http::response(['id' => 'actual-inbox-folder-id']);
        }

        return Http::response('', 202);
    });

    app(MicrosoftGraphMailService::class)
        ->setAllInboxRead('sales@gateway-ds.com', true);

    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && $request->url() === 'https://graph.microsoft.com/beta/users/sales%40gateway-ds.com/mailFolders/actual-inbox-folder-id/updateAllMessagesReadState'
            && $request['isRead'] === true
            && $request['suppressReadReceipts'] === true;
    });
});

test('bulk read falls back to graph batches when the folder action is denied', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response(['access_token' => 'graph-token', 'expires_in' => 3600]);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/mailFolders/inbox?')) {
            return Http::response(['id' => 'actual-inbox-folder-id']);
        }

        if ($request->method() === 'POST' && str_contains($request->url(), 'updateAllMessagesReadState')) {
            return Http::response(['error' => ['message' => 'Access denied']], 403);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/messages?')) {
            return Http::response(['value' => [['id' => 'message-1'], ['id' => 'message-2']]]);
        }

        if ($request->method() === 'POST' && str_ends_with($request->url(), '/$batch')) {
            return Http::response([
                'responses' => [
                    ['id' => '1', 'status' => 200],
                    ['id' => '2', 'status' => 200],
                ],
            ]);
        }

        return Http::response([], 500);
    });

    app(MicrosoftGraphMailService::class)
        ->setAllInboxRead('sales@gateway-ds.com', true);

    Http::assertSent(function ($request) {
        if ($request->method() !== 'POST' || ! str_ends_with($request->url(), '/$batch')) {
            return false;
        }

        $requests = $request['requests'];

        return count($requests) === 2
            && $requests[0]['method'] === 'PATCH'
            && $requests[0]['body']['isRead'] === true
            && str_contains($requests[0]['url'], '/messages/message-1');
    });
});

test('bulk read returns local message ids when graph write access is denied', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response(['access_token' => 'graph-token', 'expires_in' => 3600]);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/mailFolders/inbox?')) {
            return Http::response(['error' => ['message' => 'Access denied']], 403);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/mailFolders/inbox/messages?')) {
            return Http::response(['value' => [['id' => 'message-1'], ['id' => 'message-2']]]);
        }

        if ($request->method() === 'POST' && str_ends_with($request->url(), '/$batch')) {
            return Http::response(['error' => ['message' => 'Access denied']], 403);
        }

        return Http::response([], 500);
    });

    $localIds = app(MicrosoftGraphMailService::class)
        ->setAllInboxRead('sales@gateway-ds.com', true);

    expect($localIds)->toBe(['message-1', 'message-2']);
});

test('a saved secret id is ignored so mail can use the server secret value', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
        'microsoft_tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'microsoft_client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'microsoft_client_secret' => 'fa44d424-097c-4cd6-80f1-054ec9f5aefd',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);

    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ], 200),
        'https://graph.microsoft.com/*' => Http::response('', 202),
    ]);

    app(MicrosoftGraphMailService::class)
        ->actingAs($admin)
        ->sendText('ricardo@gateway-ds.com', 'melissa@gateway-ds.com', 'Review', 'Please review.');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'oauth2/v2.0/token')
            && $request['client_secret'] === 'client-secret';
    });
});

test('microsoft retries the server secret when a saved secret is rejected', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
        'microsoft_tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'microsoft_client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'microsoft_client_secret' => 'stale-secret-value~',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            if (($request['client_secret'] ?? '') === 'stale-secret-value~') {
                return Http::response([
                    'error' => 'invalid_client',
                    'error_description' => 'Invalid client secret provided.',
                ], 401);
            }

            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ], 200);
        }

        return Http::response('', 202);
    });

    app(MicrosoftGraphMailService::class)
        ->actingAs($admin)
        ->sendText('ricardo@gateway-ds.com', 'melissa@gateway-ds.com', 'Review', 'Please review.');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2/v2.0/token')
        && $request['client_secret'] === 'stale-secret-value~');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2/v2.0/token')
        && $request['client_secret'] === 'client-secret');
});

test('a super admin sends mail with that persons microsoft credentials', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
        'microsoft_tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'microsoft_client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'microsoft_client_secret' => 'super-admin-secret-value',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);

    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ], 200),
        'https://graph.microsoft.com/*' => Http::response('', 202),
    ]);

    app(MicrosoftGraphMailService::class)
        ->actingAs($admin)
        ->sendText('ricardo@gateway-ds.com', 'melissa@gateway-ds.com', 'Review', 'Please review.');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://login.microsoftonline.com/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/oauth2/v2.0/token'
            && $request['client_id'] === 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb'
            && $request['client_secret'] === 'super-admin-secret-value';
    });
});

test('system emails sent with no signed-in user use the mailbox owners microsoft credentials', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
        'microsoft_tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'microsoft_client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'microsoft_client_secret' => 'ricardo-secret-value',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
    ]);

    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'graph-token', 'expires_in' => 3600], 200),
        'https://graph.microsoft.com/*' => Http::response('', 202),
    ]);

    app(MicrosoftGraphMailService::class)
        ->sendFromMailbox('ricardo@gateway-ds.com', 'ricardo@gateway-ds.com', 'Sign-up request', '<p>Hi</p>', 'Ricardo Scarpim');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2/v2.0/token')
        && $request['client_secret'] === 'ricardo-secret-value');
});

test('impersonating a super admin without app credentials uses the master app on that mailbox', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $master = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
        'microsoft_tenant_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        'microsoft_client_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        'microsoft_client_secret' => 'master-secret-value',
    ]);
    $master->forceFill(['is_master' => true])->save();

    $larry = User::factory()->create([
        'level_id' => $level->id,
        'role' => 'super_admin',
        'microsoft_mailbox' => 'larryd@gateway-ds.com',
    ]);

    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ], 200),
        'https://graph.microsoft.com/*' => Http::response(['value' => []], 200),
    ]);

    session(['impersonator_id' => $master->id]);

    app(MicrosoftGraphMailService::class)
        ->actingAs($larry)
        ->listFolder('larryd@gateway-ds.com', 'inbox');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://login.microsoftonline.com/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/oauth2/v2.0/token'
            && $request['client_id'] === 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb'
            && $request['client_secret'] === 'master-secret-value';
    });

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/users/'.rawurlencode('larryd@gateway-ds.com').'/mailFolders/inbox/messages');
    });
});

test('a microsoft outage opens the circuit so later requests fail immediately', function () {
    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response([
            'access_token' => 'graph-token',
            'expires_in' => 3600,
        ]),
        'https://graph.microsoft.com/*' => Http::response([], 503),
    ]);

    $graph = app(MicrosoftGraphMailService::class);

    expect(fn () => $graph->unreadInboxCount('ricardo@gateway-ds.com'))
        ->toThrow(MicrosoftGraphException::class, 'Other features are still available');

    expect(fn () => $graph->recentUnread('ricardo@gateway-ds.com'))
        ->toThrow(MicrosoftGraphException::class, 'Other features are still available');

    Http::assertSentCount(2);
});

test('recent unread mail keeps the real messages after bounce notices', function () {
    $next = 'https://graph.microsoft.com/v1.0/users/'.rawurlencode('sales@gateway-ds.com').'/mailFolders/inbox/messages?$skiptoken=unread-real';

    Http::fake(function ($request) use ($next) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ]);
        }

        if (str_contains($request->url(), 'unread-real')) {
            return Http::response(['value' => [[
                'id' => 'msg-real',
                'subject' => 'Need a quote',
                'from' => ['emailAddress' => ['name' => 'Buyer', 'address' => 'buyer@example.com']],
                'bodyPreview' => 'Please price the opening',
                'receivedDateTime' => '2026-12-22T12:00:00Z',
                'isRead' => false,
            ]]]);
        }

        return Http::response([
            'value' => [[
                'id' => 'msg-bounce',
                'subject' => 'Undeliverable: notice',
                'from' => ['emailAddress' => ['address' => 'postmaster@outlook.com']],
                'bodyPreview' => 'Delivery failed',
                'receivedDateTime' => '2026-12-21T12:00:00Z',
                'isRead' => false,
            ]],
            '@odata.nextLink' => $next,
        ]);
    });

    expect(app(MicrosoftGraphMailService::class)->recentUnread('sales@gateway-ds.com'))
        ->toBe([[
            'id' => App\Support\EmailPlainText::encodeMessageId('msg-real'),
            'subject' => 'Need a quote',
            'from' => 'Buyer <buyer@example.com>',
            'preview' => 'Please price the opening',
        ]]);
});

test('microsoft 365 mail is not read outside production', function () {
    config(['services.microsoft.read_mail' => false]);
    Http::fake();

    $mail = app(MicrosoftGraphMailService::class);

    expect($mail->listFolder('sales@gateway-ds.com', 'inbox'))->toBe([
        'messages' => [],
        'nextLink' => null,
    ])
        ->and($mail->unreadInboxCount('sales@gateway-ds.com'))->toBe(0)
        ->and($mail->recentUnread('sales@gateway-ds.com'))->toBe([])
        ->and($mail->messageTimestamps('sales@gateway-ds.com', 'inbox', new DateTimeImmutable('2026-01-01')))
        ->toBe(['timestamps' => [], 'truncated' => false])
        ->and($mail->setAllInboxRead('sales@gateway-ds.com', true))->toBe([]);

    expect(fn () => $mail->readMessage('sales@gateway-ds.com', 'message-id'))
        ->toThrow(MicrosoftGraphException::class, 'only read in production');

    Http::assertNothingSent();
});
