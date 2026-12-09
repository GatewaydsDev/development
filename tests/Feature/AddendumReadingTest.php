<?php

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Models\UserLevel;
use App\Support\AddendumKeywordScan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function addendumProject(User $user): Project
{
    return Project::create([
        'name' => 'Hangar '.$user->id.'-'.uniqid(),
        'project_status_id' => ProjectStatus::idFor('quoted'),
        'priority' => 'normal',
        'created_by' => $user->id,
    ]);
}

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

    $project = addendumProject($user);

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum 4',
            'keywords' => "bond\nwarranty",
            'document' => $file,
            'link_kind' => 'project',
            'link_id' => $project->id,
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
            ->where('scanner.keywordGroups.0.label', 'Divisions & Spec Sections')
            ->where('scanner.keywordGroups.0.words', ['Division 08', '08 13', '08 14', '08 33', '08 71', '08 91'])
            ->where('scanner.keywordGroups.1.label', 'Schedules & Hardware')
            ->where('scanner.keywordGroups.2.label', 'Materials & Abbreviations')
            ->where('scanner.keywordGroups.2.words', fn ($words) => collect($words)->contains('HM') && collect($words)->contains('FR'))
            ->where('scanner.keywordGroups.3.label', 'Special Doors & Openings')
            ->where('scanner.keywordGroups.4.label', 'Bid, Pricing & Revision Terms')
            ->where('scanner.defaultKeywords', \App\Support\AddendumKeywords::defaults())
            ->where('suggestedTitle', 'Addendum scan 1')
            ->where('savedKeywords', \App\Support\AddendumKeywords::defaults()));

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

    $project = addendumProject($user);

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum 4',
            'keywords' => "bond\nwarranty",
            'document' => $file,
            'link_kind' => 'project',
            'link_id' => $project->id,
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
            ->where('readings.data.0.pages_saved', 1)
            ->where('readings.data.0.link_kind', 'project')
            ->where('readings.data.0.link_label', trim($project->fresh()->project_number.' · '.$project->name)));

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

test('a new scan title keeps the next number and the field can still be changed', function () {
    Storage::fake('local');
    $user = addendumReader();
    $project = addendumProject($user);

    \App\Models\AddendumReading::create([
        'user_id' => $user->id,
        'kind' => 'addendum',
        'title' => 'Addendum scan 2',
        'source_kind' => 'url',
        'keywords' => ['door schedule'],
        'findings' => [],
        'counts' => [],
        'missing' => [],
        'page_count' => 0,
    ]);

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('suggestedTitle', 'Addendum scan 3'));

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Hangar addendum',
            'keywords' => 'door schedule',
            'document' => UploadedFile::fake()->createWithContent('addendum.txt', 'See the door schedule.'),
            'link_kind' => 'project',
            'link_id' => $project->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(\App\Models\AddendumReading::query()->where('title', 'Hangar addendum')->exists())->toBeTrue();
});

test('an addendum scan can stay unlinked', function () {
    Storage::fake('local');
    $user = addendumReader();

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum scan 1',
            'keywords' => 'door schedule',
            'document' => UploadedFile::fake()->createWithContent('addendum.txt', 'Door schedule.'),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(\App\Models\AddendumReading::query()->where('title', 'Addendum scan 1')->first())
        ->project_id->toBeNull()
        ->lead_id->toBeNull();

    $this->actingAs($user)
        ->get(route('admin.addendum-readings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('readings.data.0.link_kind', 'none')
            ->where('readings.data.0.link_label', 'None'));

    $this->actingAs($user)
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum scan 2',
            'keywords' => 'door schedule',
            'document' => UploadedFile::fake()->createWithContent('addendum.txt', 'Door schedule.'),
            'link_kind' => 'project',
        ])
        ->assertSessionHasErrors('link_id');
});

test('reading a file reports how much of it has been read', function () {
    Storage::fake('local');
    $user = addendumReader();

    $stream = $this->actingAs($user)
        ->withHeader('Accept', 'text/event-stream, application/json')
        ->post(route('admin.addendum-readings.store'), [
            'title' => 'Addendum scan 1',
            'keywords' => 'door schedule',
            'document' => UploadedFile::fake()->createWithContent('addendum.txt', 'Door schedule on page one.'),
        ]);
    $payload = $stream->streamedContent();
    preg_match_all('/data: (\{.*\})/', $payload, $events);
    $last = json_decode((string) end($events[1]), true);

    expect($payload)->toContain('Read 1 of 1 pages')
        ->and($payload)->toContain('Checking the pages')
        ->and($last['done'])->toBeTrue()
        ->and($last['error'])->toBeFalse()
        ->and($last['percent'])->toBe(100)
        ->and($last['redirect'])->toBeString();
});

test('abbreviations match whole words and conflicting revisions are flagged with their source', function () {
    $scan = new AddendumKeywordScan;
    $result = $scan->scanPages([
        [
            'location' => 'Page 1',
            'text' => "ADDENDUM NO. 2\nDoor schedule: Opening 101 fire rating revised to 90 minutes. The frame is FR. Hollow metal is not the abbreviation. Overhead doors stay overhead.",
        ],
        [
            'location' => 'Page 2',
            'text' => "ADDENDUM NO. 3\nDoor schedule: Opening 101 fire rating revised to 60 minutes.",
        ],
    ], ['FR', 'HM', 'OH', 'hollow metal', 'fire-rated'], 'Addendum 2');

    $keywords = collect($result['findings'])->where('match_type', '!=', 'change');

    expect($keywords->contains(fn (array $finding): bool => $finding['keyword'] === 'FR' && $finding['page'] === 1 && $finding['addendum_number'] === '2'))->toBeTrue()
        ->and($keywords->contains(fn (array $finding): bool => $finding['keyword'] === 'HM'))->toBeFalse()
        ->and($keywords->contains(fn (array $finding): bool => $finding['keyword'] === 'OH'))->toBeFalse()
        ->and($keywords->contains(fn (array $finding): bool => $finding['keyword'] === 'hollow metal'))->toBeTrue();

    $ratings = collect($result['findings'])->where('change_type', 'rating');
    $review = collect($result['findings'])->first(fn (array $finding): bool => ($finding['review'] ?? null) === 'Manual Review' && $finding['change_type'] === 'conflict');

    expect($ratings)->toHaveCount(2)
        ->and($ratings->every(fn (array $finding): bool => $finding['review'] === 'Manual Review'))->toBeTrue()
        ->and($review)->not->toBeNull()
        ->and($review['summary'] ?? '')->toContain('opening 101');
});
