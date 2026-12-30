<?php

use App\Models\Company;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $level = UserLevel::firstOrCreate(
        ['name' => UserLevel::SUPER_ADMIN],
        ['permissions' => [], 'mobile_permissions' => []],
    );
    $this->admin = User::factory()->create([
        'level_id' => $level->id,
    ]);
});

it('shares company brand details with the template builder and keeps a blank website until one is saved', function () {
    Company::query()->create([
        'name' => 'Gateway Internal',
        'legal_name' => 'Gateway Door Systems LLC',
        'email' => 'office@gateway-ds.com',
        'phone_number' => '305-555-0100',
        'address_line_1' => '100 Main Street',
        'city' => 'Miami',
        'state' => 'FL',
        'postal_code' => '33101',
        'website_url' => null,
        'is_active' => true,
    ]);

    $this->actingAs($this->admin)
        ->get(route('contact-directory.email-templates.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('ContactDirectory/EmailTemplates/Index')
            ->where('companyBrand.name', 'Gateway Door Systems LLC')
            ->where('companyBrand.website', '')
            ->where('companyBrand.phone', '305-555-0100')
            ->has('statistics.total')
            ->has('statistics.active'));
});

it('builds a starter template with ai fallback and does not save it', function () {
    config(['services.ai.base_url' => '', 'services.ai.model' => '']);
    $before = EmailTemplate::count();

    $this->actingAs($this->admin)
        ->postJson(route('contact-directory.email-templates.ai-build'), [
            'prompt' => 'Write a supplier RFQ follow-up for a ballistic door bid',
            'mode' => 'full',
            'chip' => 'rfq',
        ])
        ->assertOk()
        ->assertJsonPath('fallback', true)
        ->assertJsonPath('subject', 'RFQ {{rfq_number}}: {{price_request_title}}');

    expect(EmailTemplate::count())->toBe($before);
});

it('uses a starter layout for a template chip without calling the model', function () {
    config([
        'services.ai.base_url' => 'https://ai.example.test',
        'services.ai.model' => 'demo',
        'services.ai.key' => '',
    ]);
    Http::fake();

    $this->actingAs($this->admin)
        ->postJson(route('contact-directory.email-templates.ai-build'), [
            'prompt' => 'Supplier Quote Request (RFQ)',
            'mode' => 'full',
            'chip' => 'rfq',
        ])
        ->assertOk()
        ->assertJsonPath('fallback', true)
        ->assertJsonPath('subject', 'RFQ {{rfq_number}}: {{price_request_title}}');

    Http::assertNothingSent();
});

it('uses the ai model when it returns template json', function () {
    config([
        'services.ai.base_url' => 'https://ai.example.test',
        'services.ai.model' => 'demo',
        'services.ai.key' => '',
    ]);

    Http::fake([
        'https://ai.example.test/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'name' => 'RFQ follow-up',
                        'category' => 'Supplier quotations',
                        'subject' => 'RFQ {{rfq_number}}',
                        'sections' => [[
                            'type' => 'text',
                            'heading' => '',
                            'body' => '<p>Hello {{contact_first_name}}</p>',
                        ]],
                    ]),
                ],
            ]],
        ]),
    ]);

    $response = $this->actingAs($this->admin)
        ->postJson(route('contact-directory.email-templates.ai-build'), [
            'prompt' => 'Write a supplier RFQ follow-up',
            'mode' => 'full',
        ])
        ->assertOk()
        ->assertJsonPath('fallback', false)
        ->assertJsonPath('subject', 'RFQ {{rfq_number}}')
        ->assertJsonPath('sections.0.type', 'header')
        ->assertJsonPath('sections.1.type', 'text');

    expect($response->json('body'))->toContain('data-gw-section=')
        ->and($response->json('body'))->toContain('background-color:')
        ->and($response->json('sections.2.type'))->toBe('footer');
});

it('refuses template ai for a user who cannot manage templates', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('contact-directory.email-templates.ai-build'), [
            'prompt' => 'Write a follow-up',
            'mode' => 'full',
        ])
        ->assertForbidden();
});
