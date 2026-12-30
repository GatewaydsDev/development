<?php

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function mailComposeUser(): User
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

test('guests cannot draft a new mailbox email with the ai assistant', function () {
    $this->postJson(route('mailbox.ai-compose'), [
        'instruction' => 'Write an introduction',
        'chip' => 'introduction',
    ])->assertUnauthorized();
});

test('users without mailbox access cannot draft a new mailbox email', function () {
    $user = User::factory()->create([
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'permission_overrides' => ['view-mailbox' => false],
    ]);

    $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Write an introduction',
            'chip' => 'introduction',
        ])
        ->assertForbidden();
});

test('compose ai uses a starter introduction when the model is not configured', function () {
    config([
        'services.ai.base_url' => '',
        'services.ai.chat_model' => '',
        'services.microsoft.read_mail' => false,
    ]);

    $user = mailComposeUser();

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Write an introduction',
            'chip' => 'introduction',
            'to' => 'pat@example.com',
            'subject' => '',
            'body' => '<div data-gateway-mail="letter"><p></p></div>',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'pat@example.com')
        ->assertJsonPath('fallback', true);

    expect($response->json('subject'))->toContain('Introduction')
        ->and($response->json('body'))->toContain('introduce')
        ->and($response->json('message'))->toContain('not configured');

    Http::assertNothingSent();
});

test('compose chips use a starter draft without calling the model', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
        'services.microsoft.read_mail' => false,
    ]);
    Http::fake();

    $user = mailComposeUser();

    $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => '',
            'chip' => 'introduction',
            'to' => 'pat@example.com',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'pat@example.com')
        ->assertJsonPath('fallback', true);

    Http::assertNothingSent();
});

test('compose ai sends a short plain draft instead of the full html letter', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
        'services.microsoft.read_mail' => false,
    ]);

    Http::fake([
        'https://ai.test/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => "SUBJECT: Follow up\nBODY:\n<p>Hello,</p><p>Checking in.</p>"],
            ]],
        ]),
    ]);

    $user = mailComposeUser();
    $html = '<div data-gateway-mail="letter"><p>'.str_repeat('Please review the opening schedule. ', 80).'</p></div>';

    $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Make this shorter',
            'to' => 'pat@example.com',
            'subject' => 'Schedule',
            'body' => $html,
        ])
        ->assertOk();

    Http::assertSent(function ($request) use ($html) {
        $body = (string) $request->body();

        return str_contains($request->url(), 'ai.test')
            && ! str_contains($body, 'data-gateway-mail')
            && ! str_contains($body, $html)
            && strlen($body) < 4000;
    });
});

test('compose ai keeps the typed recipient and does not send the message', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
        'services.microsoft.read_mail' => false,
    ]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'https://ai.test/v1/chat/completions')) {
            return Http::response([
                'choices' => [[
                    'message' => ['content' => implode("\n", [
                        'SUBJECT: Introduction from Gateway',
                        'BODY:',
                        '<p>Hello,</p><p>My name is Ricardo Scarpim. I would like to introduce our team.</p>',
                    ])],
                ]],
            ]);
        }

        return Http::response(['error' => 'unexpected'], 500);
    });

    $user = mailComposeUser();

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Write a client introduction',
            'chip' => 'introduction',
            'to' => 'pat@example.com',
            'subject' => '',
            'body' => '',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'pat@example.com')
        ->assertJsonPath('subject', 'Introduction from Gateway')
        ->assertJsonPath('fallback', false);

    expect($response->json('body'))->toContain('introduce our team');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'ai.test') && str_contains((string) $request->body(), 'pat@example.com'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'graph.microsoft.com') || str_ends_with(rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)), '/sendMail'));
});

test('compose ai can fill a saved template without sending', function () {
    config([
        'services.ai.base_url' => '',
        'services.ai.chat_model' => '',
    ]);

    $user = mailComposeUser();
    $template = EmailTemplate::query()->create([
        'name' => 'Client introduction',
        'category' => 'introduction',
        'visibility' => 'private',
        'is_active' => true,
        'owner_id' => $user->id,
        'subject' => 'Introduction from {{company_name}}',
        'body' => '<p>Hello,</p><p>This is {{current_user_name}} with {{company_name}}.</p>',
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Fill this introduction',
            'template_uuid' => $template->uuid,
            'to' => 'pat@example.com',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'pat@example.com')
        ->assertJsonPath('fallback', true);

    expect($response->json('subject'))->toContain('Introduction')
        ->and($response->json('body'))->toContain('Ricardo Scarpim');
});
