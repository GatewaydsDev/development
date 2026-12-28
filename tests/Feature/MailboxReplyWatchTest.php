<?php

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\MailboxReplyWatch;
use App\Models\User;
use App\Models\UserActivity;
use App\Support\EmailPlainText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function replyWatchUser(string $mailbox = 'ricardo@gateway-ds.com'): User
{
    return User::factory()->create([
        'name' => 'Ricardo Scarpim',
        'microsoft_mailbox' => $mailbox,
        'permission_overrides' => [
            'view-mailbox' => true,
            'view-dashboard' => true,
        ],
    ]);
}

function fakeReplyWatchGraph(array $messages, string $body = 'Please confirm the bid due date for the lobby doors.', int $graphStatus = 200): void
{
    Cache::flush();
    config([
        'services.microsoft.tenant_id' => 'tenant-id',
        'services.microsoft.client_id' => 'client-id',
        'services.microsoft.client_secret' => 'client-secret',
        'services.microsoft.read_mail' => true,
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
    ]);

    Http::fake(function ($request) use ($messages, $body, $graphStatus) {
        if (str_contains($request->url(), 'login.microsoftonline.com')) {
            return Http::response([
                'access_token' => 'graph-token',
                'expires_in' => 3600,
            ]);
        }

        if (str_contains($request->url(), 'https://ai.test/v1/chat/completions')) {
            return Http::response([
                'choices' => [[
                    'message' => ['content' => implode("\n", [
                        'ACTION: Reply All',
                        'TO: buyer@gateway-ds.com',
                        'CC: larryd@gateway-ds.com',
                        'SUBJECT: RE: Lobby doors bid inquiry',
                        'TEMPLATE: Company Introduction',
                        'FLAGS: none',
                        'BODY:',
                        '<p>Hello Buyer,</p><p>Thank you for the lobby doors inquiry. We will confirm the bid date from the drawings.</p><p>Ricardo Scarpim</p>',
                    ])],
                ]],
            ]);
        }

        if ($graphStatus !== 200 && str_contains($request->url(), 'graph.microsoft.com')) {
            return Http::response(['error' => ['code' => 'InvalidAuthenticationToken']], $graphStatus);
        }

        $path = rawurldecode((string) (parse_url($request->url(), PHP_URL_PATH) ?? ''));

        if ($request->method() === 'POST' && str_ends_with($path, '/sendMail')) {
            return Http::response('', 202);
        }

        if ($request->method() === 'POST' && str_ends_with($path, '/messages')) {
            return Http::response(['id' => 'draft-1']);
        }

        if (str_contains($path, '/attachments')) {
            return Http::response(['value' => []]);
        }

        if (preg_match('#/messages/[^/?]+$#', $path) === 1) {
            $id = basename($path);
            $match = collect($messages)->firstWhere('id', $id) ?? $messages[0];

            return Http::response([
                'id' => $match['id'],
                'subject' => $match['subject'],
                'from' => ['emailAddress' => ['name' => $match['from_name'], 'address' => $match['from_email']]],
                'toRecipients' => [
                    ['emailAddress' => ['address' => 'ricardo@gateway-ds.com']],
                    ['emailAddress' => ['address' => 'larryd@gateway-ds.com']],
                ],
                'ccRecipients' => [],
                'receivedDateTime' => $match['received_at'] ?? now()->utc()->toIso8601String(),
                'body' => [
                    'contentType' => 'text',
                    'content' => $body,
                ],
                'hasAttachments' => false,
            ]);
        }

        $payload = [
            'value' => array_map(fn (array $message): array => [
                'id' => $message['id'],
                'conversationId' => 'conv-1',
                'subject' => $message['subject'],
                'from' => ['emailAddress' => ['name' => $message['from_name'], 'address' => $message['from_email']]],
                'toRecipients' => [
                    ['emailAddress' => ['address' => 'ricardo@gateway-ds.com']],
                    ['emailAddress' => ['address' => 'larryd@gateway-ds.com']],
                ],
                'bodyPreview' => $message['preview'] ?? $body,
                'receivedDateTime' => $message['received_at'] ?? now()->utc()->toIso8601String(),
                'isRead' => false,
                'hasAttachments' => false,
            ], $messages),
        ];

        if (str_contains($path, '/messages/delta')) {
            $payload['@odata.deltaLink'] = 'https://graph.microsoft.com/v1.0/me/mailFolders/inbox/messages/delta?$deltatoken=watch-1';
        }

        return Http::response($payload);
    });
}

test('guests cannot poll the reply watcher', function () {
    $this->getJson(route('mailbox.reply-watch'))->assertUnauthorized();
});

test('the reply watcher queues a draft for the signed-in mailbox and does not send it', function () {
    $user = replyWatchUser();
    EmailTemplate::query()->create([
        'name' => 'Company Introduction',
        'category' => 'Bid Invitations',
        'subject' => 'Bid Inquiry: {{project_name}}',
        'body' => '<p>Hello {{contact_name}},</p><p>Thank you for the {{project_name}} inquiry.</p>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeReplyWatchGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]]);

    $response = $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonPath('items.0.to', 'buyer@gateway-ds.com')
        ->assertJsonPath('items.0.template_used', 'Company Introduction');

    expect($response->json('items.0.cc'))->toContain('larryd@gateway-ds.com')
        ->and($response->json('items.0.body'))->toContain('lobby doors')
        ->and($response->json('notice'))->toContain('Nothing is sent');

    $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonCount(1, 'items');

    expect(MailboxReplyWatch::query()->where('user_id', $user->id)->count())->toBe(1);

    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'ricardo@gateway-ds.com') || str_contains($request->url(), 'ricardo%40gateway-ds.com'));
});

test('the reply watcher leaves marketing mail out and does not read another mailbox', function () {
    $user = replyWatchUser();
    $other = replyWatchUser('larryd@gateway-ds.com');
    fakeReplyWatchGraph([
        [
            'id' => 'msg-usfcr',
            'subject' => 'USFCR weekly newsletter',
            'from_name' => 'USFCR',
            'from_email' => 'news@usfcr.example',
            'preview' => 'Unsubscribe from this marketing newsletter',
        ],
    ]);

    $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonPath('items', []);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'larryd@gateway-ds.com') || str_contains($request->url(), 'larryd%40gateway-ds.com'));

    $this->actingAs($other)
        ->postJson(route('mailbox.reply-watch.skip'), [
            'id' => EmailPlainText::encodeMessageId('msg-usfcr'),
        ])
        ->assertNotFound();
});

test('an unmatched watcher email stays pending until the template is approved', function () {
    $user = replyWatchUser();
    fakeReplyWatchGraph([[
        'id' => 'msg-survey',
        'subject' => 'Please complete the vendor packet',
        'from_name' => 'Pat Lee',
        'from_email' => 'pat@gateway-ds.com',
    ]], 'Please complete the vendor packet and return it.');

    $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonPath('items.0.status', 'pending_template_approval')
        ->assertJsonPath('items.0.body', '');

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-watch.approve'), [
            'id' => EmailPlainText::encodeMessageId('msg-survey'),
            'to' => 'pat@gateway-ds.com',
            'subject' => 'RE: Please complete the vendor packet',
            'body' => '<p>Thank you. We received the vendor packet.</p>',
        ])
        ->assertStatus(422);

    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-watch.template'), [
            'id' => EmailPlainText::encodeMessageId('msg-survey'),
            'name' => 'Vendor packet reply',
            'subject' => 'RE: {{project_name}}',
            'body' => '<p>Hello {{contact_name}},</p><p>We received the vendor packet.</p>',
        ])
        ->assertOk()
        ->assertJsonPath('item.status', 'pending_approval');

    expect(EmailTemplate::query()->where('name', 'Vendor packet reply')->where('owner_id', $user->id)->exists())->toBeTrue();
});

test('approving a watched reply sends it only after verify flags are acknowledged', function () {
    $user = replyWatchUser();
    EmailTemplate::query()->create([
        'name' => 'Company Introduction',
        'category' => 'Bid Invitations',
        'subject' => 'Bid Inquiry: {{project_name}}',
        'body' => '<p>Hello {{contact_name}},</p><p>Thank you for the {{project_name}} inquiry.</p>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeReplyWatchGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]]);

    $this->actingAs($user)->getJson(route('mailbox.reply-watch'))->assertOk();

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-watch.approve'), [
            'id' => EmailPlainText::encodeMessageId('msg-bid'),
            'to' => 'buyer@gateway-ds.com',
            'cc' => 'larryd@gateway-ds.com',
            'subject' => 'RE: Lobby doors bid inquiry',
            'body' => '<p>Thank you. [VERIFY: bid date]</p>',
        ])
        ->assertStatus(422);

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-watch.approve'), [
            'id' => EmailPlainText::encodeMessageId('msg-bid'),
            'to' => 'buyer@gateway-ds.com',
            'cc' => 'larryd@gateway-ds.com',
            'subject' => 'RE: Lobby doors bid inquiry',
            'body' => '<p>Thank you. [VERIFY: bid date]</p>',
            'acknowledge_flags' => true,
        ])
        ->assertOk();

    $watch = MailboxReplyWatch::query()->where('user_id', $user->id)->first();

    expect($watch?->status)->toBe(MailboxReplyWatch::SENT)
        ->and($watch?->approved_at)->not->toBeNull()
        ->and($watch?->sent_message_id)->toBe('msg-bid');

    $activity = UserActivity::query()->where('action', 'approved reply watcher send')->latest('id')->first();

    expect($activity)->not->toBeNull()
        ->and($activity?->metadata['user_id'] ?? null)->toBe($user->id)
        ->and($activity?->metadata['message_id'] ?? null)->toBe('msg-bid')
        ->and($activity?->metadata['sent_message_id'] ?? null)->toBe('msg-bid');
});

test('skip snooze and block decisions stay on the signed-in user queue', function () {
    $user = replyWatchUser();
    EmailTemplate::query()->create([
        'name' => 'Company Introduction',
        'category' => 'Bid Invitations',
        'subject' => 'Bid Inquiry: {{project_name}}',
        'body' => '<p>Hello {{contact_name}},</p><p>Thank you for the {{project_name}} inquiry.</p>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeReplyWatchGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]]);

    $this->actingAs($user)->getJson(route('mailbox.reply-watch'))->assertOk();

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-watch.snooze'), [
            'id' => EmailPlainText::encodeMessageId('msg-bid'),
        ])
        ->assertOk();

    expect(MailboxReplyWatch::query()->where('user_id', $user->id)->value('status'))->toBe(MailboxReplyWatch::SNOOZED);

    $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonPath('items', []);

    MailboxReplyWatch::query()->where('user_id', $user->id)->update([
        'status' => MailboxReplyWatch::PENDING_APPROVAL,
        'snoozed_until' => null,
    ]);

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-watch.block'), [
            'id' => EmailPlainText::encodeMessageId('msg-bid'),
        ])
        ->assertOk();

    expect(MailboxReplyWatch::query()->where('user_id', $user->id)->value('status'))->toBe(MailboxReplyWatch::BLOCKED);
});

test('a graph 401 pauses the watcher and asks to reconnect', function () {
    $user = replyWatchUser();
    fakeReplyWatchGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]], graphStatus: 401);

    $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonPath('reconnect', true)
        ->assertJsonPath('paused', true)
        ->assertJsonPath('items', []);
});

test('the reply watcher leaves older unread mail out of the AI queue', function () {
    $user = replyWatchUser();
    EmailTemplate::query()->create([
        'name' => 'Company Introduction',
        'category' => 'Bid Invitations',
        'subject' => 'Bid Inquiry: {{project_name}}',
        'body' => '<p>Hello {{contact_name}},</p><p>Thank you for the {{project_name}} inquiry.</p>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeReplyWatchGraph([
        [
            'id' => 'msg-old',
            'subject' => 'Lobby doors bid inquiry',
            'from_name' => 'Buyer',
            'from_email' => 'buyer@gateway-ds.com',
            'received_at' => now()->subDays(3)->utc()->toIso8601String(),
        ],
        [
            'id' => 'msg-today',
            'subject' => 'Lobby doors bid inquiry',
            'from_name' => 'Buyer',
            'from_email' => 'buyer@gateway-ds.com',
            'received_at' => now()->utc()->toIso8601String(),
        ],
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonCount(1, 'items');

    expect($response->json('items.0.id'))->toBe(EmailPlainText::encodeMessageId('msg-today'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'ai.test') && str_contains((string) $request->body(), 'msg-old'));
});

test('local mail listing stays off for the reply watcher', function () {
    $user = replyWatchUser();
    config(['services.microsoft.read_mail' => false]);

    $this->actingAs($user)
        ->getJson(route('mailbox.reply-watch'))
        ->assertOk()
        ->assertJsonPath('items', [])
        ->assertJsonPath('notice', 'Microsoft 365 mail listing is off in this environment. Open the live mailbox to check unread mail.');
});
