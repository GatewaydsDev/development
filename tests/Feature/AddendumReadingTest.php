<?php

use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function addendumReader(): User
{
    $level = UserLevel::firstOrCreate([
        'name' => UserLevel::SUPER_ADMIN,
    ]);

    return User::factory()->create([
        'level_id' => $level->id,
    ]);
}

test('a lead message is read for door specifications', function () {
    $found = \App\Support\DrawingDescriptions::mentionedIn(
        'Need your prices for BLAST DOORS. Confirm the door type and the hollow metal frame.',
    );

    expect($found)->toContain('blast resistant door')
        ->and($found)->toContain('door')
        ->and($found)->toContain('door types')
        ->and($found)->toContain('hollow metal frame');
});

test('an addendum reading stores keyword matches and the words that are missing', function () {
    Storage::fake('local');
    $user = addendumReader();
    $file = UploadedFile::fake()->createWithContent(
        'addendum-4.txt',
        "SECTION 1.2\nThe contractor shall provide a performance bond.\nNo other term appears here.\n",
    );

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum 4',
            'keywords' => "bond\nwarranty",
            'document' => $file,
        ])
        ->assertRedirect();

    $reading = $user->fresh() ? \App\Models\AddendumReading::query()->first() : null;

    expect($reading)->not->toBeNull()
        ->and($reading?->counts['bond'] ?? 0)->toBeGreaterThan(0)
        ->and($reading?->missing)->toBe(['warranty'])
        ->and(collect($reading?->findings)->contains(fn (array $finding): bool => $finding['keyword'] === 'bond' && $finding['match_type'] === 'exact'))->toBeTrue()
        ->and($reading?->findings[0]['location'] ?? '')->toContain('1.2');

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.show', $reading))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/AddendumReadings/Show')
            ->where('reading.missing.0', 'warranty'));
});

test('drawing scanner offers door and window descriptions', function () {
    $user = addendumReader();

    $this->actingAs($user)
        ->get(route('admin.drawing-scans.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('scanner.keywordGroups.0.label', 'Normal doors')
            ->where('scanner.keywordGroups.0.words', fn ($words) => collect($words)->contains('door types')
                && collect($words)->contains('single doors')
                && collect($words)->contains('hollow metal door'))
            ->where('scanner.keywordGroups.1.label', 'Special doors')
            ->where('scanner.keywordGroups.1.words', fn ($words) => collect($words)->contains('bullet resistant door')
                && collect($words)->contains('blast resistant door')
                && collect($words)->contains('acoustic door')
                && collect($words)->contains('radio frequency door')
                && collect($words)->contains('forced entry door')
                && collect($words)->contains('SCIF door')
                && collect($words)->contains('fire door')
                && collect($words)->contains('sliding door'))
            ->where('scanner.keywordGroups.2.label', 'Door parts')
            ->where('scanner.keywordGroups.2.words', fn ($words) => collect($words)->contains('louvers')
                && collect($words)->contains('frame')
                && collect($words)->contains('jamb')
                && collect($words)->contains('head')
                && collect($words)->contains('sill')
                && collect($words)->contains('frame types'))
            ->where('scanner.keywordGroups.3.label', 'Windows')
            ->where('scanner.keywordGroups.3.words', fn ($words) => collect($words)->contains('window types'))
            ->where('scanner.keywordGroups.4.label', 'Window parts')
            ->where('scanner.keywordGroups.4.words', fn ($words) => collect($words)->contains('window frame')
                && collect($words)->contains('sash')
                && collect($words)->contains('sill receptor')));
});

test('addendum scanner offers door and window keywords and keeps saved words', function () {
    $user = addendumReader();

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('scanner.keywordGroups.0.label', 'Normal doors')
            ->where('scanner.keywordGroups.1.label', 'Special doors')
            ->where('scanner.keywordGroups.2.label', 'Door parts')
            ->where('scanner.keywordGroups.3.label', 'Windows')
            ->where('scanner.keywordGroups.4.label', 'Window parts')
            ->where('savedKeywords', ['door', 'frame', 'window']));

    $this->actingAs($user)
        ->put(route('admin.addendum-readings.saved-keywords.update'), [
            'words' => ['bond', 'retainage'],
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('savedKeywords', ['bond', 'retainage']));
});

test('drawing scanner keeps saved keywords for the next search', function () {
    $user = addendumReader();

    $this->actingAs($user)
        ->get(route('admin.drawing-scans.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('savedKeywords', ['door', 'frame', 'window']));

    $this->actingAs($user)
        ->put(route('admin.drawing-scans.saved-keywords.update'), [
            'words' => ['door', 'frame', 'windows'],
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->get(route('admin.drawing-scans.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('savedKeywords', ['door', 'frame', 'windows']));
});

test('a saved addendum search comes back with the same findings', function () {
    Storage::fake('local');
    $user = addendumReader();
    $file = UploadedFile::fake()->createWithContent(
        'addendum-4.txt',
        "SECTION 1.2\nThe contractor shall provide a performance bond.\n",
    );

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum 4',
            'keywords' => "bond\nwarranty",
            'document' => $file,
        ])
        ->assertRedirect();

    $reading = \App\Models\AddendumReading::query()->firstOrFail();

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.search.store', $reading), [
            'query' => 'bond',
            'closed_keywords' => ['warranty'],
            'picked' => ['page:1'],
        ])
        ->assertRedirect(route('admin.addendum-readings.index'))
        ->assertSessionHas('success');

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('readings.data.0.pages_saved', 1));

    $reading->refresh();

    expect($reading->saved_search['query'] ?? null)->toBe('bond')
        ->and($reading->saved_search['closed_keywords'] ?? null)->toBe(['warranty'])
        ->and($reading->saved_search['picked'] ?? null)->toBe(['page:1']);

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.show', $reading))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('reading.saved_search.query', 'bond')
            ->where('reading.saved_search.closed_keywords', ['warranty'])
            ->where('reading.saved_search.picked', ['page:1']));
});
