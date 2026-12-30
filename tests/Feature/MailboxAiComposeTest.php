<?php

use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Project;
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
            'instruction' => 'Use this saved template',
            'template_uuid' => $template->uuid,
            'to' => 'pat@example.com',
            'body' => '<p>Hello,</p><p>This is {{current_user_name}} with {{company_name}}.</p>',
        ])
        ->assertOk()
        ->assertJsonPath('to', 'pat@example.com')
        ->assertJsonPath('fallback', true);

    expect($response->json('values.current_user_name'))->toBe('Ricardo Scarpim')
        ->and($response->json('replace_only'))->toBeTrue()
        ->and($response->json('body'))->toContain('{{current_user_name}}');
});

test('compose ai lists companies before filling company information', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
    ]);
    Http::fake();

    $user = mailComposeUser();
    Company::query()->create([
        'name' => 'Gateway Internal',
        'legal_name' => 'Gateway Door Systems LLC',
        'city' => 'Miami',
        'is_active' => true,
    ]);
    ContactCompany::query()->create([
        'name' => 'Harbor Builders',
        'city' => 'Tampa',
        'is_active' => true,
    ]);
    $template = EmailTemplate::query()->create([
        'name' => 'Company Introduction',
        'category' => 'Bid Invitations',
        'visibility' => 'private',
        'is_active' => true,
        'owner_id' => $user->id,
        'subject' => 'Introduction from {{company_name}}',
        'body' => '<p>Hello,</p><p>This is {{current_user_name}} with {{company_name}}.</p>',
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Add company information to this template',
            'chip' => 'fill_company',
            'template_uuid' => $template->uuid,
            'to' => 'pat@example.com',
            'subject' => 'Introduction from {{company_name}}',
            'body' => '<p>Hello,</p><p>This is {{current_user_name}} with {{company_name}}.</p>',
        ])
        ->assertOk()
        ->assertJsonPath('action', 'SHOW_RECORD_PICKER')
        ->assertJsonPath('table', 'companies')
        ->assertJsonPath('fill_variables', false)
        ->assertJsonPath('needs_company', true)
        ->assertJsonPath('replace_only', true);

    $names = collect($response->json('companies'))->pluck('name');

    expect($names)->toContain('Gateway Door Systems LLC')
        ->and($names)->toContain('Harbor Builders')
        ->and($response->json('body'))->toContain('{{company_name}}')
        ->and($response->json('values'))->toBeNull()
        ->and($response->json('message'))->not->toContain('matching fields were filled');

    Http::assertNothingSent();
});

test('compose ai fills the confirmed company without rewriting the template', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
    ]);
    Http::fake();

    $user = mailComposeUser();
    $company = ContactCompany::query()->create([
        'name' => 'Harbor Builders',
        'city' => 'Tampa',
        'website' => 'https://harbor.test',
        'address_line_1' => '20 Dock Street',
        'is_active' => true,
    ]);
    $body = '<table data-gw-section="header"><tr><td><p>Hello {{current_user_name}} at {{company_name}}</p></td></tr></table>';

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Add company information to this template',
            'chip' => 'fill_company',
            'company_uuid' => $company->uuid,
            'company_source' => 'contact',
            'to' => 'pat@example.com',
            'subject' => 'Introduction from {{company_name}}',
            'body' => $body,
            'known_values' => [
                'project_name' => 'Harbor Tower',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('action', 'UPDATE_EMAIL')
        ->assertJsonPath('fill_variables', true)
        ->assertJsonPath('replace_only', true)
        ->assertJsonMissingPath('needs_company');

    expect($response->json('body'))->toBe($body)
        ->and($response->json('values.company_name'))->toBe('Harbor Builders')
        ->and($response->json('values.company_website'))->toBe('https://harbor.test')
        ->and($response->json('values.current_user_name'))->toBe('Ricardo Scarpim')
        ->and($response->json('values.lead_company'))->toBe('Harbor Builders');

    Http::assertNothingSent();
});

test('compose ai keeps the saved template layout, colors, images, and sections', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
    ]);
    Http::fake();

    $user = mailComposeUser();
    $body = '<table role="presentation" data-gw-section="header" style="background-color:#047857;"><tr><td style="color:#ffffff;"><img src="/images/Gateway_Door_Systems_Logo.png" alt=""><p>Hello {{current_user_name}}</p></td></tr></table>';
    $template = EmailTemplate::query()->create([
        'name' => 'Designed introduction',
        'category' => 'introduction',
        'visibility' => 'private',
        'is_active' => true,
        'owner_id' => $user->id,
        'subject' => 'Introduction from {{company_name}}',
        'body' => $body,
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'Use this saved template',
            'template_uuid' => $template->uuid,
            'to' => 'pat@example.com',
            'body' => $body,
        ])
        ->assertOk()
        ->assertJsonPath('to', 'pat@example.com');

    expect($response->json('body'))->toBe($body)
        ->and($response->json('replace_only'))->toBeTrue()
        ->and($response->json('values.current_user_name'))->toBe('Ricardo Scarpim');

    Http::assertNothingSent();
});

test('compose ai lists projects without filling the email yet', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
    ]);
    Http::fake();

    $user = User::factory()->create([
        'name' => 'Ricardo Scarpim',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'permission_overrides' => [
            'view-mailbox' => true,
            'view-dashboard' => true,
            'view-projects' => true,
        ],
    ]);
    Project::query()->create([
        'name' => 'Harbor Tower',
        'project_number' => 'P-100',
        'scope_summary' => 'Doors and hardware',
    ]);
    $body = '<p>Hello {{contact_first_name}},</p><p>{{project_name}} is due {{bid_due_date}}.</p>';

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'show me a list of projects',
            'to' => 'pat@example.com',
            'subject' => 'Bid invitation for {{project_name}}',
            'body' => $body,
        ])
        ->assertOk()
        ->assertJsonPath('action', 'SHOW_RECORD_PICKER')
        ->assertJsonPath('table', 'projects')
        ->assertJsonPath('fill_variables', false)
        ->assertJsonPath('subject', 'Bid invitation for {{project_name}}')
        ->assertJsonPath('body', $body);

    expect(collect($response->json('records'))->pluck('name'))->toContain('Harbor Tower')
        ->and($response->json('variables'))->toBe([])
        ->and($response->json('message'))->toContain('Select one')
        ->and($response->json('message'))->not->toContain('matching fields were filled');

    Http::assertNothingSent();
});

test('compose ai fills a selected project without rewriting the template', function () {
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.key' => 'test-key',
        'services.ai.chat_model' => 'gemma-test',
    ]);
    Http::fake();

    $user = User::factory()->create([
        'name' => 'Ricardo Scarpim',
        'microsoft_mailbox' => 'ricardo@gateway-ds.com',
        'permission_overrides' => [
            'view-mailbox' => true,
            'view-dashboard' => true,
            'view-projects' => true,
        ],
    ]);
    $project = Project::query()->create([
        'name' => 'Harbor Tower',
        'project_number' => 'P-100',
        'scope_summary' => 'Doors and hardware',
    ]);
    $body = '<p>Hello {{contact_first_name}},</p><p>{{project_name}} scope: {{scope_summary}}.</p>';

    $response = $this->actingAs($user)
        ->postJson(route('mailbox.ai-compose'), [
            'instruction' => 'show me a list of projects',
            'record_uuid' => $project->uuid,
            'record_table' => 'projects',
            'record_source' => 'project',
            'to' => 'pat@example.com',
            'subject' => 'Bid invitation for {{project_name}}',
            'body' => $body,
        ])
        ->assertOk()
        ->assertJsonPath('action', 'UPDATE_EMAIL')
        ->assertJsonPath('fill_variables', true)
        ->assertJsonPath('replace_only', true)
        ->assertJsonPath('body', $body);

    expect($response->json('values.project_name'))->toBe('Harbor Tower')
        ->and($response->json('values.scope_summary'))->toBe('Doors and hardware')
        ->and($response->json('variables.project_name'))->toBe('Harbor Tower')
        ->and($response->json('body'))->toContain('{{contact_first_name}}')
        ->and($response->json('message'))->toContain('project_name')
        ->and($response->json('message'))->toContain('Review them');

    Http::assertNothingSent();
});
