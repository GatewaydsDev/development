<?php

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Support\EmailPlainText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function replyAssistUser(): User
{
    return User::factory()->create([
        'name' => 'Ricardo Scarpim',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'permission_overrides' => [
            'view-mailbox' => true,
            'view-dashboard' => true,
        ],
    ]);
}

function fakeReplyAssistGraph(array $messages, string $body = 'Please confirm the bid due date for the lobby doors.'): void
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

    Http::fake(function ($request) use ($messages, $body) {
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
                        'ACTION: Reply',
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

        $path = rawurldecode((string) (parse_url($request->url(), PHP_URL_PATH) ?? ''));

        if ($request->method() === 'POST' && str_ends_with($path, '/sendMail')) {
            return Http::response('', 202);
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

        if (str_contains($request->url(), 'conversationId')) {
            return Http::response([
                'value' => array_map(fn (array $message): array => [
                    'id' => $message['id'],
                    'conversationId' => 'conv-1',
                    'subject' => $message['subject'],
                    'from' => ['emailAddress' => ['name' => $message['from_name'], 'address' => $message['from_email']]],
                    'toRecipients' => [
                        ['emailAddress' => ['address' => 'ricardo@gateway-ds.com']],
                        ['emailAddress' => ['address' => 'larryd@gateway-ds.com']],
                    ],
                    'bodyPreview' => $body,
                    'receivedDateTime' => $message['received_at'] ?? now()->utc()->toIso8601String(),
                    'isRead' => false,
                ], $messages),
            ]);
        }

        return Http::response([
            'value' => array_map(fn (array $message): array => [
                'id' => $message['id'],
                'conversationId' => 'conv-1',
                'subject' => $message['subject'],
                'from' => ['emailAddress' => ['name' => $message['from_name'], 'address' => $message['from_email']]],
                'toRecipients' => [
                    ['emailAddress' => ['address' => 'ricardo@gateway-ds.com']],
                ],
                'bodyPreview' => $message['preview'] ?? $body,
                'receivedDateTime' => $message['received_at'] ?? now()->utc()->toIso8601String(),
                'isRead' => false,
                'hasAttachments' => false,
            ], $messages),
        ]);
    });
}

test('guests cannot check mailbox replies', function () {
    $this->postJson(route('mailbox.reply-check'))->assertUnauthorized();
});

test('checking unread mail drafts a reply and does not send it', function () {
    $user = replyAssistUser();
    EmailTemplate::query()->create([
        'name' => 'Company Introduction',
        'category' => 'Bid Invitations',
        'subject' => 'Bid Inquiry: {{project_name}}',
        'body' => '<p>Hello {{contact_name}},</p><p>Thank you for the {{project_name}} inquiry.</p>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeReplyAssistGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]]);

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.reply-check'))
        ->assertOk()
        ->assertJsonPath('cards.0.to', 'buyer@gateway-ds.com')
        ->assertJsonPath('cards.0.template_used', 'Company Introduction');

    expect($response->json('cards.0.body'))->toContain('lobby doors')
        ->and($response->json('cards.0.cc'))->toContain('larryd@gateway-ds.com')
        ->and($response->json('notice'))->toContain('Nothing is sent');

    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));
});

test('marketing and blocked mail are left out of the reply check', function () {
    $user = replyAssistUser();
    fakeReplyAssistGraph([
        [
            'id' => 'msg-usfcr',
            'subject' => 'USFCR weekly newsletter',
            'from_name' => 'USFCR',
            'from_email' => 'news@usfcr.example',
            'preview' => 'Unsubscribe from this marketing newsletter',
        ],
        [
            'id' => 'msg-bounce',
            'subject' => 'Undeliverable: Project update',
            'from_name' => 'Mail Delivery',
            'from_email' => 'mailer-daemon@gateway-ds.com',
            'preview' => 'Delivery has failed',
        ],
    ]);

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-check'))
        ->assertOk()
        ->assertJsonPath('cards', [])
        ->assertJsonPath('notice', 'No unread inbox messages from today need a reply. Older unread mail was left out.');
});

test('an unmatched email proposes a template and does not send a reply', function () {
    $user = replyAssistUser();
    fakeReplyAssistGraph([[
        'id' => 'msg-survey',
        'subject' => 'Please complete the vendor packet',
        'from_name' => 'Pat Lee',
        'from_email' => 'pat@gateway-ds.com',
    ]], 'Please complete the vendor packet and return it.');

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.reply-check'))
        ->assertOk()
        ->assertJsonPath('cards.0.action', 'Hold for Info')
        ->assertJsonPath('cards.0.template_used', 'NEW TEMPLATE - Approval Needed');

    expect($response->json('cards.0.proposed_template.name'))->not->toBeEmpty()
        ->and($response->json('cards.0.body'))->toBe('');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'ai.test'));
    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));
});

test('approving a reply sends it and a verify flag blocks the send', function () {
    $user = replyAssistUser();
    fakeReplyAssistGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]]);

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-check.approve'), [
            'id' => EmailPlainText::encodeMessageId('msg-bid'),
            'to' => 'buyer@gateway-ds.com',
            'cc' => 'larryd@gateway-ds.com',
            'subject' => 'RE: Lobby doors bid inquiry',
            'body' => '<p>Thank you. [VERIFY: bid date]</p>',
        ])
        ->assertStatus(422);

    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-check.approve'), [
            'id' => EmailPlainText::encodeMessageId('msg-bid'),
            'to' => 'buyer@gateway-ds.com',
            'cc' => 'larryd@gateway-ds.com',
            'subject' => 'RE: Lobby doors bid inquiry',
            'body' => '<p>Thank you. We will confirm the bid date from the drawings.</p>',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'The reply was sent.');

    Http::assertSent(function ($request) {
        if (! str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail')) {
            return false;
        }

        $message = $request->data()['message'] ?? [];
        $to = $message['toRecipients'][0]['emailAddress']['address'] ?? null;
        $cc = $message['ccRecipients'][0]['emailAddress']['address'] ?? null;

        return $to === 'buyer@gateway-ds.com' && $cc === 'larryd@gateway-ds.com';
    });
});

test('saving a proposed template requires an explicit request', function () {
    $user = replyAssistUser();

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-check.template'), [
            'id' => 'card-1',
            'name' => 'Vendor packet reply',
            'subject' => 'RE: {{project_name}}',
            'body' => '<p>Hello {{contact_name}},</p><p>We received the vendor packet.</p>',
        ])
        ->assertOk()
        ->assertJsonPath('template.name', 'Vendor packet reply');

    expect(EmailTemplate::query()->where('name', 'Vendor packet reply')->where('owner_id', $user->id)->exists())->toBeTrue();
});

test('the assistant lists unread mail for a reply check without sending', function () {
    $user = replyAssistUser();
    fakeReplyAssistGraph([[
        'id' => 'msg-bid',
        'subject' => 'Lobby doors bid inquiry',
        'from_name' => 'Buyer',
        'from_email' => 'buyer@gateway-ds.com',
    ]]);

    $reply = $this->actingAs($user)
        ->postJson(route('ai-assistant.chat'), [
            'messages' => [
                ['role' => 'user', 'content' => 'Check for emails'],
            ],
        ])
        ->assertOk()
        ->json('reply');

    expect($reply)
        ->toContain('Lobby doors bid inquiry')
        ->toContain('Nothing is sent until you approve it');

    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));
});

test('local mail listing stays off for the reply check', function () {
    $user = replyAssistUser();
    config(['services.microsoft.read_mail' => false]);

    $this->actingAs($user)
        ->postJson(route('mailbox.reply-check'))
        ->assertOk()
        ->assertJsonPath('cards', [])
        ->assertJsonPath('notice', 'Microsoft 365 mail listing is off in this environment. Open the live mailbox to check unread mail.');
});
