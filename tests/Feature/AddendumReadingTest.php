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
            ->where('scanner.keywordGroups.0.label', 'Door descriptions')
            ->where('scanner.keywordGroups.0.words', fn ($words) => collect($words)->contains('door types')
                && collect($words)->contains('louvers')
                && collect($words)->contains('frame')
                && collect($words)->contains('single doors')
                && collect($words)->contains('jamb')
                && collect($words)->contains('head')
                && collect($words)->contains('sill')
                && collect($words)->contains('frame types'))
            ->where('scanner.keywordGroups.1.label', 'Window descriptions')
            ->where('scanner.keywordGroups.1.words', fn ($words) => collect($words)->contains('window types')
                && collect($words)->contains('window frame')
                && collect($words)->contains('sash')
                && collect($words)->contains('sill receptor')));
});

test('drawing scanner keeps saved keywords for the next search', function () {
    $user = addendumReader();

    $this->actingAs($user)
        ->get(route('admin.drawing-scans.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('savedKeywords', ['door', 'doors', 'windows']));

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
