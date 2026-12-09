<?php

use App\Models\OshaSection;
use App\Models\User;
use App\Models\UserLevel;
use Laravel\Sanctum\Sanctum;

function oshaUser(string $levelName): User
{
    $level = UserLevel::firstOrCreate(['name' => $levelName]);
    $level->forceFill(['permissions' => $level->defaultPermissions()])->save();

    return User::factory()->create(['level_id' => $level->id]);
}

function oshaPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Ladder Safety & Fall Protection',
        'osha_code' => '1926.1053',
        'category' => 'Fall Protection',
        'installation_types' => ['Doors'],
        'content' => '<p>Inspect the ladder before climbing.</p>',
        'key_takeaways' => "Inspect the ladder\nKeep three points of contact",
        'is_active' => true,
    ], $overrides);
}

test('administrators manage osha topics and foremen present them', function () {
    $admin = oshaUser(UserLevel::ADMIN);
    $foreman = oshaUser(UserLevel::FOREMAN);

    $this->actingAs($foreman)->get(route('admin.osha-sections.create'))->assertForbidden();
    $this->actingAs(oshaUser(UserLevel::USER))->get(route('admin.osha-sections.index'))->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.osha-sections.store'), oshaPayload())
        ->assertRedirect();

    $section = OshaSection::query()->firstOrFail();
    expect($section->title)->toBe('Ladder Safety & Fall Protection')
        ->and($section->category?->name)->toBe('Fall Protection')
        ->and($section->installation_types)->toBe(['Doors'])
        ->and($section->created_by)->toBe($admin->id);

    $this->actingAs($foreman)
        ->post(route('admin.osha-sections.categories.store'), ['name' => 'New category'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.osha-sections.categories.store'), ['name' => 'fall protection'])
        ->assertRedirect();

    expect(\App\Models\OshaCategory::query()->count())->toBe(1);

    $this->actingAs($foreman)
        ->get(route('admin.osha-sections.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canManage', false)
            ->has('sections.data', 1)
            ->where('sections.data.0.title', 'Ladder Safety & Fall Protection'));

    $this->actingAs($foreman)
        ->post(route('admin.osha-sections.presentations.store', $section), ['note' => 'Crew of four'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($section->presentations()->count())->toBe(1);

    $this->actingAs($admin)
        ->patch(route('admin.osha-sections.update', $section), oshaPayload([
            'title' => 'Ladder safety',
            'is_active' => false,
        ]))
        ->assertRedirect(route('admin.osha-sections.show', $section));

    $this->actingAs($foreman)
        ->get(route('admin.osha-sections.show', $section))
        ->assertNotFound();

    $this->actingAs($admin)
        ->delete(route('admin.osha-sections.destroy', $section))
        ->assertRedirect(route('admin.osha-sections.index'));

    expect(OshaSection::query()->find($section->id))->toBeNull()
        ->and(OshaSection::withTrashed()->find($section->id))->not->toBeNull();
});

test('the mobile api lists active topics and blocks foremen from editing them', function () {
    $admin = oshaUser(UserLevel::ADMIN);
    $foreman = oshaUser(UserLevel::FOREMAN);

    Sanctum::actingAs($admin);
    $this->postJson('/api/osha-sections', oshaPayload())
        ->assertCreated()
        ->assertJsonPath('data.title', 'Ladder Safety & Fall Protection');

    $hidden = OshaSection::create(oshaPayload([
        'title' => 'Hidden topic',
        'is_active' => false,
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
    ]));

    Sanctum::actingAs($foreman);
    $this->getJson('/api/osha-sections?search=Ladder')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.osha_code', '1926.1053')
        ->assertJsonMissing(['title' => 'Hidden topic']);

    $visible = OshaSection::query()->where('title', 'Ladder Safety & Fall Protection')->firstOrFail();

    $this->getJson('/api/osha-sections/'.$visible->uuid)
        ->assertOk()
        ->assertJsonPath('data.content', '<p>Inspect the ladder before climbing.</p>');

    $this->getJson('/api/osha-sections/'.$hidden->uuid)->assertNotFound();

    $this->postJson('/api/osha-sections/'.$visible->uuid.'/presentations', ['note' => 'Toolbox talk'])
        ->assertCreated();

    $this->postJson('/api/osha-sections', oshaPayload(['title' => 'Nope']))
        ->assertForbidden();
});

test('the osha seeder loads each 1926 topic once', function () {
    $seeder = new \Database\Seeders\OshaSectionSeeder;
    $seeder->run();
    $seeder->run();

    expect(OshaSection::query()->count())->toBe(12)
        ->and(OshaSection::query()->where('osha_code', '1926.1053')->first()?->installation_types)->toBe(['Overhead Doors'])
        ->and(OshaSection::query()->where('osha_code', '1926.250')->first()?->category?->name)->toBe('Material Handling')
        ->and(OshaSection::query()->where('osha_code', '1926.300')->first()?->category?->name)->toBe('Tools & Equipment')
        ->and(OshaSection::query()->where('osha_code', '1926.59')->first()?->category?->name)->toBe('Hazard Communication')
        ->and(OshaSection::query()->where('is_active', true)->count())->toBe(12)
        ->and(OshaSection::query()->whereJsonContains('installation_types', 'Doors')->count())->toBe(5)
        ->and(OshaSection::query()->whereJsonContains('installation_types', 'Heavy Doors')->count())->toBe(3)
        ->and(OshaSection::query()->whereJsonContains('installation_types', 'Overhead Doors')->count())->toBe(4);
});
