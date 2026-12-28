<?php

use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\Expense;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Http;

test('a quick search finds a supplier and opens that contact', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create(['level_id' => $level->id]);
    $supplier = ContactDirectoryContact::create([
        'first_name' => 'Ada',
        'last_name' => 'Krieger',
        'contact_type' => 'supplier',
        'supplier_name' => 'Krieger Specialty',
        'owner_id' => $admin->id,
    ]);
    ContactDirectoryContact::create([
        'first_name' => 'Buyer',
        'contact_type' => 'customer',
        'supplier_name' => 'Krieger Specialty',
        'owner_id' => $admin->id,
    ]);
    $project = Project::create([
        'name' => 'Krieger lab',
        'project_number' => 'P-42',
        'priority' => 'normal',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->getJson(route('admin.quick-search', ['type' => 'suppliers', 'q' => 'Krieger']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.title', 'Krieger Specialty')
        ->assertJsonPath('results.0.href', route('contact-directory.contacts.show', $supplier));

    $this->actingAs($admin)->getJson(route('admin.quick-search', ['type' => 'projects', 'q' => 'P-42']))
        ->assertOk()
        ->assertJsonPath('results.0.title', 'Krieger lab')
        ->assertJsonPath('results.0.href', route('admin.projects.show', $project));
});

test('a quick search stays inside the records that person can open', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::VISITOR]);
    $visitor = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($visitor)->getJson(route('admin.quick-search', ['type' => 'suppliers', 'q' => 'Krieger']))
        ->assertForbidden();
});

test('a quick search looks across modules at once', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create(['level_id' => $level->id]);
    ContactDirectoryContact::create([
        'first_name' => 'Ada',
        'last_name' => 'Krieger',
        'contact_type' => 'supplier',
        'supplier_name' => 'Krieger Specialty',
        'owner_id' => $admin->id,
    ]);
    Project::create([
        'name' => 'Krieger lab',
        'project_number' => 'P-42',
        'priority' => 'normal',
        'created_by' => $admin->id,
    ]);
    Expense::query()->create([
        'user_id' => $admin->id,
        'spent_on' => '2026-12-14',
        'expense_date' => '2026-12-14',
        'person_name' => 'Alex Rivera',
        'payee' => 'Krieger Supply',
        'vendor_name' => 'Krieger Supply',
        'description' => 'Locks',
        'category' => 'supplies',
        'amount' => '40.00',
        'expense_number' => 'EXP-2026-0099',
    ]);

    $response = $this->actingAs($admin)->getJson(route('admin.quick-search', ['q' => 'Krieger']));

    $response->assertOk();
    $ids = collect($response->json('groups'))->pluck('id')->all();

    expect($ids)->toContain('suppliers')
        ->and($ids)->toContain('projects')
        ->and($ids)->toContain('expenses');

    $response->assertJsonFragment(['title' => 'Krieger Specialty'])
        ->assertJsonFragment(['title' => 'Krieger lab'])
        ->assertJsonFragment(['title' => 'EXP-2026-0099']);
});

test('a search question is answered by the project model with pages that person can open', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create(['level_id' => $level->id]);
    $expense = Expense::query()->create([
        'user_id' => $admin->id,
        'spent_on' => '2026-12-14',
        'person_name' => 'Alex Rivera',
        'payee' => 'Lockmasters',
        'vendor_name' => 'Lockmasters',
        'description' => 'Course',
        'category' => 'course',
        'amount' => '850.00',
        'expense_number' => 'EXP-2026-0008',
    ]);
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.model' => 'gemma-test',
        'services.ai.search_model' => 'gemma-test',
        'services.ai.key' => 'test-key',
    ]);
    Http::fake([
        'ai.test/*' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'answer' => 'Add a product from Create Product.',
                        'links' => ['products.create', 'https://evil.example', 'expense-'.$expense->id],
                    ]),
                ],
            ]],
        ]),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.quick-search.guide', ['q' => 'where do I add a new product']))
        ->assertOk()
        ->assertJsonPath('available', true)
        ->assertJsonPath('answer', 'Add a product from Create Product.')
        ->assertJsonPath('links.0.href', route('admin.products.create'))
        ->assertJsonMissing(['href' => 'https://evil.example']);

    Http::assertSent(fn ($request): bool => $request->data()['model'] === 'gemma-test'
        && $request->hasHeader('Authorization', 'Bearer test-key'));

    $visitor = User::factory()->create(['level_id' => UserLevel::firstOrCreate(['name' => UserLevel::VISITOR])->id]);
    Http::fake([
        'ai.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => '{"answer":"Open Create Product.","links":["products.create"]}'],
            ]],
        ]),
    ]);

    $denied = $this->actingAs($visitor)
        ->getJson(route('admin.quick-search.guide', ['q' => 'where do I add a new product']))
        ->assertOk()
        ->json('links');

    expect(collect($denied)->pluck('href'))->not->toContain(route('admin.products.create'));
});

test('a short action such as new user suggests the user creation page', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN]);
    $admin = User::factory()->create(['level_id' => $level->id]);
    config([
        'services.ai.base_url' => 'https://ai.test/v1',
        'services.ai.search_model' => 'gemma-test',
        'services.ai.key' => 'test-key',
    ]);
    Http::fake([
        'ai.test/*' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => '{"answer":"Add a user from User Management.","links":["users.create","users.index","made-up"]}',
                ],
            ]],
        ]),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.quick-search.guide', ['q' => 'new user']))
        ->assertOk()
        ->assertJsonPath('answer', 'Add a user from User Management.')
        ->assertJsonPath('links.0.href', route('admin.users.create'))
        ->assertJsonPath('links.0.title', 'Add User')
        ->assertJsonPath('links.1.href', route('admin.users.index'))
        ->assertJsonMissing(['href' => 'made-up']);

    config(['services.ai.base_url' => '', 'services.ai.search_model' => '']);

    $this->actingAs($admin)
        ->getJson(route('admin.quick-search.guide', ['q' => 'new user']))
        ->assertOk()
        ->assertJsonPath('available', false)
        ->assertJsonPath('links.0.href', route('admin.users.create'));

    $visitor = User::factory()->create(['level_id' => UserLevel::firstOrCreate(['name' => UserLevel::VISITOR])->id]);

    expect(collect($this->actingAs($visitor)
        ->getJson(route('admin.quick-search.guide', ['q' => 'new user']))
        ->assertOk()
        ->json('links'))->pluck('href'))->not->toContain(route('admin.users.create'));
});
