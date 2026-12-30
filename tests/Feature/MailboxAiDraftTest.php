<?php

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Support\EmailPlainText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function mailAiUser(string $mailbox = 'ricardo@gateway-ds.com'): User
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

function fakeMailAiGraph(array $message, string $body, ?string $aiBody = null): void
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

    Http::fake(function ($request) use ($message, $body, $aiBody) {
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
                        'TO: someone-else@example.com',
                        'CC: nobody@example.com',
                        'SUBJECT: RE: '.$message['subject'],
                        'FLAGS: none',
                        'BODY:',
                        $aiBody ?? '<p>Hello Lori,</p><p>Please send the job address for freight. We will confirm sizes before quoting.</p><p>Ricardo Scarpim</p>',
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
            return Http::response([
                'id' => $message['id'],
                'conversationId' => 'conv-rfq',
                'subject' => $message['subject'],
                'from' => ['emailAddress' => ['name' => $message['from_name'], 'address' => $message['from_email']]],
                'toRecipients' => [
                    ['emailAddress' => ['name' => 'Ricardo Scarpim', 'address' => 'ricardo@gateway-ds.com']],
                    ['emailAddress' => ['name' => 'Larry', 'address' => 'larryd@gateway-ds.com']],
                ],
                'ccRecipients' => [],
                'receivedDateTime' => now()->utc()->toIso8601String(),
                'body' => [
                    'contentType' => 'text',
                    'content' => $body,
                ],
                'hasAttachments' => false,
            ]);
        }

        if (str_contains($request->url(), 'conversationId')) {
            return Http::response([
                'value' => [[
                    'id' => $message['id'],
                    'conversationId' => 'conv-rfq',
                    'subject' => $message['subject'],
                    'from' => ['emailAddress' => ['name' => $message['from_name'], 'address' => $message['from_email']]],
                    'toRecipients' => [
                        ['emailAddress' => ['address' => 'ricardo@gateway-ds.com']],
                        ['emailAddress' => ['address' => 'larryd@gateway-ds.com']],
                    ],
                    'ccRecipients' => [],
                    'bodyPreview' => $body,
                    'receivedDateTime' => now()->utc()->toIso8601String(),
                    'isRead' => false,
                ]],
            ]);
        }

        return Http::response(['value' => []]);
    });
}

test('guests cannot draft a mailbox reply with the ai assistant', function () {
    $this->postJson(route('mailbox.ai-draft'), [
        'message' => EmailPlainText::encodeMessageId('msg-rfq'),
    ])->assertUnauthorized();
});

test('users without mailbox access cannot draft a mailbox reply', function () {
    $user = User::factory()->create([
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'permission_overrides' => ['view-mailbox' => false],
    ]);

    $this->actingAs($user)
        ->postJson(route('mailbox.ai-draft'), [
            'message' => EmailPlainText::encodeMessageId('msg-rfq'),
        ])
        ->assertForbidden();
});

test('the ai draft keeps reply-all recipients and does not send the message', function () {
    $user = mailAiUser();
    fakeMailAiGraph([
        'id' => 'msg-rfq',
        'subject' => 'FW: GDS RFQ 1228-03 | Three overhead door packages',
        'from_name' => 'Lori Nenstiel',
        'from_email' => 'lori@example.com',
    ], "Please send the job address for freight.\n\nOn Monday, Larry wrote:\nWe still need sizes.");

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-draft'), [
            'message' => EmailPlainText::encodeMessageId('msg-rfq'),
            'mode' => 'reply_all',
            'folder' => 'inbox',
            'status' => 'unread',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'lori@example.com')
        ->assertJsonPath('cc', 'larryd@gateway-ds.com');

    expect($response->json('subject'))->toStartWith('RE:')
        ->and($response->json('body'))->toContain('job address')
        ->and($response->json('body_current'))->toContain('job address')
        ->and($response->json('body_previous_reply'))->toContain('Larry wrote')
        ->and($response->json('detected.rfq_numbers'))->not->toBeEmpty();

    Http::assertNotSent(fn ($request) => str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'ai.test') && str_contains((string) $request->body(), '1228-03'));
});

test('a saved template is merged into the ai draft without inventing a new recipient list', function () {
    $user = mailAiUser();
    $template = EmailTemplate::query()->create([
        'name' => 'RFQ freight reply',
        'category' => 'Bid Invitations',
        'subject' => 'RE: {{project_name}}',
        'body' => '<p>Hello {{contact_name}},</p><p>Please send the job address for {{rfq_number}}.</p>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeMailAiGraph([
        'id' => 'msg-rfq',
        'subject' => 'GDS RFQ 1228-03 | Three overhead door packages',
        'from_name' => 'Lori Nenstiel',
        'from_email' => 'lori@example.com',
    ], 'Please quote the overhead doors and send freight pricing.', '<p>Hello Lori Nenstiel,</p><p>Please send the job address for GDS RFQ 1228-03. Pricing stays pending until sizes are confirmed.</p>');

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-draft'), [
            'message' => EmailPlainText::encodeMessageId('msg-rfq'),
            'mode' => 'ai_mode',
            'template_uuid' => $template->uuid,
            'instruction' => 'Include job address request and ask for material-only vs. installed lead times',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'lori@example.com')
        ->assertJsonPath('cc', 'larryd@gateway-ds.com')
        ->assertJsonPath('template_used', 'RFQ freight reply');

    expect($response->json('body'))->toContain('job address')
        ->and($response->json('body'))->not->toContain('{{contact_name}}');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'ai.test')
        && str_contains((string) $request->body(), 'RFQ freight reply')
        && str_contains((string) $request->body(), 'material-only'));
});

test('a designed template keeps its layout when the ai draft loads it', function () {
    $user = mailAiUser();
    $template = EmailTemplate::query()->create([
        'name' => 'Designed RFQ reply',
        'category' => 'Bid Invitations',
        'subject' => 'RE: {{project_name}}',
        'body' => '<table role="presentation" data-gw-section="header" style="background-color:#065f46;"><tr><td><img src="/images/Gateway_Door_Systems_Logo.png" alt=""><p>Hello {{contact_name}},</p><p>Please send the job address for {{rfq_number}}.</p></td></tr></table>',
        'is_active' => true,
        'owner_id' => $user->id,
        'visibility' => 'organization',
    ]);
    fakeMailAiGraph([
        'id' => 'msg-rfq',
        'subject' => 'GDS RFQ 1228-03 | Three overhead door packages',
        'from_name' => 'Lori Nenstiel',
        'from_email' => 'lori@example.com',
    ], 'Please quote the overhead doors and send freight pricing.', '<p>Hello Lori Nenstiel,</p><p>Please send the job address for GDS RFQ 1228-03.</p>');

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-draft'), [
            'message' => EmailPlainText::encodeMessageId('msg-rfq'),
            'mode' => 'ai_mode',
            'template_uuid' => $template->uuid,
            'instruction' => 'Include job address request',
        ])
        ->assertOk()
        ->assertJsonPath('template_used', 'Designed RFQ reply');

    expect($response->json('body'))->toContain('data-gw-section="header"')
        ->and($response->json('body'))->toContain('background-color:#065f46')
        ->and($response->json('body'))->toContain('/images/Gateway_Door_Systems_Logo.png')
        ->and($response->json('body'))->toContain('job address')
        ->and($response->json('body'))->not->toContain('{{contact_name}}');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'ai.test')
        && str_contains((string) $request->body(), 'Designed RFQ reply'));
});

test('a plain reply keeps the sender on to and leaves cc empty', function () {
    $user = mailAiUser();
    fakeMailAiGraph([
        'id' => 'msg-rfq',
        'subject' => 'Garden Spot Indoor Practice Facility',
        'from_name' => 'Fred Deisher',
        'from_email' => 'fred@example.com',
    ], 'Can you confirm the bid date?');

    $this->actingAs($user)
        ->postJson(route('mailbox.ai-draft'), [
            'message' => EmailPlainText::encodeMessageId('msg-rfq'),
            'mode' => 'reply',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'fred@example.com')
        ->assertJsonPath('cc', '');
});

test('a forward draft leaves recipients empty so the user can choose them', function () {
    $user = mailAiUser();
    fakeMailAiGraph([
        'id' => 'msg-rfq',
        'subject' => 'GDS RFQ 1228-03 | Three overhead door packages',
        'from_name' => 'Lori Nenstiel',
        'from_email' => 'lori@example.com',
    ], 'Please forward the job address for freight.');

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-draft'), [
            'message' => EmailPlainText::encodeMessageId('msg-rfq'),
            'mode' => 'forward',
        ])
        ->assertOk()
        ->assertJsonPath('to', '')
        ->assertJsonPath('cc', '')
        ->assertJsonPath('action', 'forward');

    expect($response->json('subject'))->toStartWith('FW:')
        ->and($response->json('candidates'))->not->toBeEmpty();
});
