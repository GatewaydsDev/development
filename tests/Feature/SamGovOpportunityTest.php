<?php

use App\Models\SamGovOpportunity;
use App\Models\User;
use App\Models\UserLevel;
use App\Services\SamGov\SamGovOpportunityImporter;
use App\Services\SamGov\SamGovQuota;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Cache::flush();
});

function samGovAdmin(): User
{
    $level = UserLevel::firstOrCreate([
        'name' => UserLevel::SUPER_ADMIN,
    ]);

    return User::factory()->create([
        'level_id' => $level->id,
    ]);
}

function samGovOpportunityPayload(): array
{
    return [
        'noticeId' => 'notice-100',
        'title' => 'Replace the secure door package',
        'solicitationNumber' => 'SOL-100',
        'fullParentPathName' => 'DEPARTMENT.AGENCY.OFFICE',
        'type' => 'Solicitation',
        'baseType' => 'Solicitation',
        'postedDate' => '2026-12-01',
        'responseDeadLine' => '2026-12-20T17:00:00-05:00',
        'archiveDate' => '2027-01-01',
        'typeOfSetAsideDescription' => 'Total Small Business',
        'naicsCode' => '238350',
        'classificationCode' => 'Y1AA',
        'placeOfPerformance' => [
            'streetAddress' => '1800 F Street NW',
            'streetAddress2' => 'Suite 200',
            'city' => ['code' => '123', 'name' => 'Arlington'],
            'state' => ['code' => 'VA', 'name' => 'Virginia'],
            'zip' => '22201',
        ],
        'uiLink' => 'https://sam.gov/opp/notice-100/view',
        'resourceLinks' => [
            'https://sam.gov/files/drawing.pdf',
            'not-a-url',
        ],
    ];
}

test('a sam.gov opportunity is created once and updated on the next import', function () {
    $payload = samGovOpportunityPayload();
    $importer = app(SamGovOpportunityImporter::class);

    $first = $importer->import([$payload, 'skip-me', ['title' => 'Missing notice']]);

    expect($first)->toBe(['imported' => 1, 'updated' => 0, 'skipped' => 2])
        ->and(SamGovOpportunity::query()->count())->toBe(1);

    $saved = SamGovOpportunity::query()->firstOrFail();

    expect($saved->notice_id)->toBe('notice-100')
        ->and($saved->solicitation_number)->toBe('SOL-100')
        ->and($saved->opportunity_type)->toBe('Solicitation')
        ->and($saved->place_of_performance_street)->toBe('1800 F Street NW')
        ->and($saved->place_of_performance_street2)->toBe('Suite 200')
        ->and($saved->place_of_performance_city)->toBe('Arlington')
        ->and($saved->addressLabel())->toBe('1800 F Street NW, Suite 200, Arlington, VA, 22201')
        ->and($saved->documentCount())->toBe(1)
        ->and($saved->place_of_performance_state)->toBe('VA')
        ->and($saved->place_of_performance_zip)->toBe('22201')
        ->and($saved->resource_links)->toBe(['https://sam.gov/files/drawing.pdf'])
        ->and($saved->raw_data['noticeId'])->toBe('notice-100')
        ->and($saved->posted_date?->toDateString())->toBe('2026-12-01')
        ->and($saved->response_deadline)->not->toBeNull()
        ->and($saved->last_synced_at)->not->toBeNull();

    $second = $importer->import([array_merge($payload, ['title' => 'Updated door package'])]);

    expect($second)->toBe(['imported' => 0, 'updated' => 1, 'skipped' => 0])
        ->and(SamGovOpportunity::query()->count())->toBe(1)
        ->and($saved->fresh()->title)->toBe('Updated door package');
});

test('missing sam.gov place and link values stay empty', function () {
    app(SamGovOpportunityImporter::class)->import([[
        'noticeId' => 'notice-200',
        'title' => 'Door hardware',
        'uiLink' => 'null',
        'resourceLinks' => null,
        'placeOfPerformance' => null,
        'responseDeadLine' => null,
    ]]);

    $saved = SamGovOpportunity::query()->where('notice_id', 'notice-200')->firstOrFail();

    expect($saved->ui_link)->toBeNull()
        ->and($saved->resource_links)->toBeNull()
        ->and($saved->place_of_performance_state)->toBeNull()
        ->and($saved->response_deadline)->toBeNull();
});

test('samgov sync collects every page and verifies the reported total', function () {
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.sync_page_delay_ms' => 0,
        'services.sam_gov.sync_max_pages' => 50,
    ]);
    Http::preventStrayRequests();
    $firstPage = [];

    for ($number = 0; $number < 1000; $number++) {
        $firstPage[] = [
            'noticeId' => 'notice-'.$number,
            'title' => 'Door '.$number,
            'solicitationNumber' => 'SOL-SHARED',
            'postedDate' => '2026-12-01',
        ];
    }

    Http::fake([
        'https://api.sam.gov/*' => Http::sequence()
            ->push([
                'totalRecords' => 1001,
                'opportunitiesData' => $firstPage,
            ])
            ->push([
                'totalRecords' => 1001,
                'opportunitiesData' => [[
                    'noticeId' => 'notice-1000',
                    'title' => 'Last door',
                    'solicitationNumber' => 'SOL-SHARED',
                    'postedDate' => '2026-12-02',
                ]],
            ]),
    ]);

    $this->artisan('samgov:sync --postedFrom=2026-12-01 --postedTo=2026-12-02')
        ->expectsOutputToContain('Imported: 1001')
        ->expectsOutputToContain('SAM.gov totalRecords: 1001. Fetched: 1001. Deduplicated: 1001.')
        ->assertSuccessful();

    expect(SamGovOpportunity::query()->count())->toBe(1001);
    Http::assertSentCount(2);
    $sent = Http::recorded();
    parse_str((string) parse_url($sent[0][0]->url(), PHP_URL_QUERY), $first);
    parse_str((string) parse_url($sent[1][0]->url(), PHP_URL_QUERY), $second);

    expect($first['limit'])->toBe('1000')
        ->and($first['offset'])->toBe('0')
        ->and($first['postedFrom'])->toBe('11/30/2026')
        ->and($first['postedTo'])->toBe('12/03/2026')
        ->and($second['offset'])->toBe('1')
        ->and($second['limit'])->toBe('1000')
        ->and(isset($first['ptype']))->toBeFalse()
        ->and(isset($first['ncode']))->toBeFalse()
        ->and(isset($first['status']))->toBeFalse()
        ->and(isset($first['typeOfSetAside']))->toBeFalse();
});

test('samgov sync deduplicates by notice id and keeps separate amendments', function () {
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.sync_page_delay_ms' => 0,
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'totalRecords' => 3,
            'opportunitiesData' => [
                ['noticeId' => 'notice-a', 'title' => 'Original door', 'solicitationNumber' => 'SOL-1', 'postedDate' => '2026-12-01'],
                ['noticeId' => 'notice-a', 'title' => 'Revised door', 'solicitationNumber' => 'SOL-1', 'postedDate' => '2026-12-02'],
                ['noticeId' => 'notice-b', 'title' => 'Amendment', 'solicitationNumber' => 'SOL-1', 'postedDate' => '2026-12-03'],
            ],
        ]),
    ]);

    $this->artisan('samgov:sync --postedFrom=2026-12-01 --postedTo=2026-12-07')
        ->expectsOutputToContain('Deduplicated: 2.')
        ->assertSuccessful();

    expect(SamGovOpportunity::query()->count())->toBe(2)
        ->and(SamGovOpportunity::query()->where('notice_id', 'notice-a')->value('title'))->toBe('Revised door')
        ->and(SamGovOpportunity::query()->where('notice_id', 'notice-b')->value('solicitation_number'))->toBe('SOL-1');
});

test('samgov sync reports an incomplete download when records are missing', function () {
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.sync_page_delay_ms' => 0,
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'totalRecords' => 5,
            'opportunitiesData' => [samGovOpportunityPayload()],
        ]),
    ]);

    $this->artisan('samgov:sync --postedFrom=2026-12-01 --postedTo=2026-12-02')
        ->expectsOutputToContain('SAM.gov reported 5 records, but 1 were collected')
        ->assertFailed();
});

test('samgov sync stops when sam.gov returns an error', function () {
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.sync_page_delay_ms' => 0,
    ]);
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'errorMessage' => 'Invalid key SAM-aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        ], 429),
    ]);

    $this->artisan('samgov:sync --postedFrom=2026-12-01 --postedTo=2026-12-02')
        ->expectsOutputToContain('Imported: 0')
        ->expectsOutputToContain('SAM.gov rate limit was reached. Try again later. Invalid key [redacted]')
        ->doesntExpectOutputToContain('SAM-aaaaaaaa')
        ->assertFailed();

    Http::assertSentCount(1);
});

test('the daily sam.gov refresh requests one recent page', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.sync_page_delay_ms' => 0,
        'services.sam_gov.daily_sync_days' => 1,
        'services.sam_gov.daily_sync_limit' => 1000,
        'services.sam_gov.daily_sync_max_pages' => 1,
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'totalRecords' => 1,
            'opportunitiesData' => [samGovOpportunityPayload()],
        ]),
    ]);

    $this->artisan('samgov:sync-daily')
        ->expectsOutputToContain('Posted range: 2026-12-01 to 2026-12-02')
        ->expectsOutputToContain('Imported: 1')
        ->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request['postedFrom'] === '11/30/2026'
        && $request['postedTo'] === '12/03/2026'
        && (int) $request['limit'] === 1000
        && (int) $request['offset'] === 0
        && ! isset($request['status'])
        && ! isset($request['ptype'])
        && ! isset($request['ncode'])
        && $request['api_key'] === 'test-sam-key');

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'samgov:sync-daily'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 6 * * *')
        ->and($event->timezone)->toBe('America/New_York');

    Carbon::setTestNow();
});

test('opening the second page of opportunities marks that page as current', function () {
    foreach (range(1, 11) as $number) {
        SamGovOpportunity::query()->create([
            'notice_id' => 'notice-page-'.$number,
            'title' => 'Opportunity '.$number,
            'posted_date' => now()->subMinutes($number),
        ]);
    }

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.index', ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('opportunities.current_page', 2)
            ->where('opportunities.links', function (mixed $links): bool {
                $links = collect($links);

                return $links->contains(fn (array $link): bool => $link['label'] === '2' && $link['active'] === true)
                    && ! $links->contains(fn (array $link): bool => $link['label'] === '1' && $link['active'] === true);
            })
        );
});

test('a daily quota sync keeps opportunities already saved', function () {
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 3,
        'services.sam_gov.sync_page_delay_ms' => 0,
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'errorMessage' => 'Daily API request limit was reached. Message throttled out',
        ], 429),
    ]);
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-kept',
        'title' => 'Saved door package',
    ]);

    $this->artisan('samgov:sync --postedFrom=2026-12-01 --postedTo=2026-12-02')
        ->expectsOutputToContain('Daily API request limit was reached. Try again later. Message throttled out.')
        ->assertFailed();

    expect(SamGovOpportunity::query()->where('notice_id', 'notice-kept')->value('title'))->toBe('Saved door package');
    Http::assertSentCount(1);

    $this->artisan('samgov:sync --postedFrom=2026-12-01 --postedTo=2026-12-02')
        ->expectsOutputToContain('Daily API request limit was reached.')
        ->assertFailed();

    Http::assertSentCount(1);
});

test('the opportunities dashboard warns when the sam.gov daily quota is exhausted', function () {
    Cache::put('sam_gov.daily_quota', [
        'message' => SamGovQuota::MESSAGE,
        'recorded_at' => now()->toIso8601String(),
    ], now()->addDay());
    Http::preventStrayRequests();
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-kept',
        'title' => 'Saved door package',
        'scope_of_work' => null,
    ]);

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('quota.exhausted', true)
            ->where('quota.message', SamGovQuota::MESSAGE)
            ->where('opportunities.data.0.notice_id', 'notice-kept')
        );

    $opportunity = SamGovOpportunity::query()->where('notice_id', 'notice-kept')->firstOrFail();

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.show', $opportunity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('opportunity.scope_of_work', null)
            ->where('opportunity.scope_error', null)
        );

    $this->actingAs(samGovAdmin())
        ->post(route('admin.sam-gov.opportunities.description', $opportunity))
        ->assertRedirect()
        ->assertSessionHas('scope_error', SamGovQuota::MESSAGE);

    Http::assertNothingSent();
    expect($opportunity->fresh()->title)->toBe('Saved door package');
});

test('the government opportunities directory is available to bid viewers', function () {
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-300',
        'title' => 'Museum door replacement',
        'full_parent_path_name' => 'GENERAL SERVICES ADMINISTRATION.PUBLIC BUILDINGS SERVICE',
        'opportunity_type' => 'Solicitation',
        'place_of_performance_street' => '1800 F Street NW',
        'place_of_performance_city' => 'Arlington',
        'place_of_performance_state' => 'VA',
        'place_of_performance_zip' => '22201',
        'resource_links' => ['https://sam.gov/files/drawing.pdf'],
        'posted_date' => '2026-12-02 00:00:00',
        'response_deadline' => now()->addDays(10),
        'last_synced_at' => now(),
        'scope_of_work' => '<p>Replace the museum doors and hardware.</p>',
        'raw_data' => [
            'noticeId' => 'notice-300',
            'active' => 'Yes',
            'api_key' => 'SAM-aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        ],
    ]);

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Government/Opportunities/Index')
            ->where('opportunities.data.0.title', 'Museum door replacement')
            ->where('opportunities.data.0.agency', 'GENERAL SERVICES ADMINISTRATION.PUBLIC BUILDINGS SERVICE')
            ->where('opportunities.data.0.address', '1800 F Street NW, Arlington, VA, 22201')
            ->where('opportunities.data.0.document_count', 1)
            ->where('summary.total', 1)
            ->missing('opportunities.data.0.raw_data')
        );

    $opportunity = SamGovOpportunity::query()->where('notice_id', 'notice-300')->firstOrFail();

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.show', $opportunity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Government/Opportunities/Show')
            ->where('opportunity.notice_id', 'notice-300')
            ->where('opportunity.status', 'Open')
            ->where('opportunity.raw_data.noticeId', 'notice-300')
            ->where('opportunity.scope_of_work', '<p>Replace the museum doors and hardware.</p>')
            ->missing('opportunity.raw_data.api_key')
        );
});

test('opening an opportunity stores the sam.gov scope of work without exposing the api key', function () {
    config([
        'services.sam_gov.description_url' => 'https://api.sam.gov/prod/opportunities/v1/noticedesc',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/prod/opportunities/v1/noticedesc*' => Http::response([
            'description' => '<p>Install the secure doors.</p><script>alert(1)</script><a href="javascript:alert(1)">bad</a><a href="https://sam.gov/scope">scope file</a><p>See the attached scope.</p>',
        ]),
    ]);
    $opportunity = SamGovOpportunity::query()->create([
        'notice_id' => 'notice-scope',
        'title' => 'Secure door scope',
    ]);

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.show', $opportunity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('opportunity.scope_of_work', null)
        );

    Http::assertNothingSent();

    $this->actingAs(samGovAdmin())
        ->post(route('admin.sam-gov.opportunities.description', $opportunity))
        ->assertRedirect();

    expect($opportunity->fresh()->scope_of_work)->toContain('Install the secure doors.');

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.show', $opportunity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('opportunity.scope_of_work', fn (mixed $value): bool => is_string($value)
                && str_contains($value, 'Install the secure doors.')
                && str_contains($value, 'See the attached scope.')
                && str_contains($value, 'https://sam.gov/scope')
                && ! str_contains(strtolower($value), '<script')
                && ! str_contains(strtolower($value), 'javascript:')
                && ! str_contains($value, 'alert(1)')
                && ! str_contains($value, 'test-sam-key'))
            ->where('opportunity.scope_error', null)
        );

    $this->actingAs(samGovAdmin())
        ->post(route('admin.sam-gov.opportunities.description', $opportunity))
        ->assertRedirect();

    Http::assertSentCount(1);
});

test('opportunity rows open sam.gov from the saved link without calling the api', function () {
    Http::preventStrayRequests();
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-link',
        'title' => 'Linked notice',
        'ui_link' => 'https://sam.gov/opp/notice-link/view',
    ]);
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-fallback',
        'title' => 'Fallback notice',
        'ui_link' => 'https://evil.example/phish',
    ]);

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('opportunities.data', function ($rows): bool {
                $rows = collect($rows)->keyBy('notice_id');

                return $rows['notice-link']['sam_url'] === 'https://sam.gov/opp/notice-link/view'
                    && $rows['notice-fallback']['sam_url'] === 'https://sam.gov/opp/notice-fallback/view';
            })
        );

    Http::assertNothingSent();
});

test('opportunity filters search the local database', function () {
    Http::preventStrayRequests();
    Http::fake();
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-va',
        'title' => 'Virginia door package',
        'opportunity_type' => 'Solicitation',
        'place_of_performance_state' => 'VA',
        'naics_code' => '238350',
        'posted_date' => '2026-12-01 00:00:00',
    ]);
    SamGovOpportunity::query()->create([
        'notice_id' => 'notice-tx',
        'title' => 'Texas hardware',
        'opportunity_type' => 'Sources Sought',
        'place_of_performance_state' => 'TX',
        'naics_code' => '332510',
        'posted_date' => '2026-11-01 00:00:00',
    ]);

    $this->actingAs(samGovAdmin())
        ->get(route('admin.sam-gov.opportunities.search', [
            'keywords' => 'door',
            'state' => 'VA',
            'type' => 'Solicitation',
            'naics' => '238',
            'posted_from' => '2026-12-01',
            'posted_to' => '2026-12-02',
            'sort' => 'title',
            'direction' => 'asc',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Government/Opportunities/Index')
            ->has('opportunities.data', 1)
            ->where('opportunities.data.0.notice_id', 'notice-va')
        );

    Http::assertNothingSent();
});

test('syncing from the directory stores one sam.gov page', function () {
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.sync_page_delay_ms' => 0,
    ]);
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'totalRecords' => 1,
            'opportunitiesData' => [samGovOpportunityPayload()],
        ]),
    ]);

    $this->actingAs(samGovAdmin())
        ->post(route('admin.sam-gov.opportunities.sync'), [
            'posted_from' => '2026-12-01',
            'posted_to' => '2026-12-02',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(SamGovOpportunity::query()->where('notice_id', 'notice-100')->exists())->toBeTrue();
    Http::assertSentCount(1);
});

test('a user who cannot view bids cannot open sam.gov opportunities', function () {
    $level = UserLevel::firstOrCreate(['name' => UserLevel::FOREMAN]);
    $user = User::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->get(route('admin.sam-gov.opportunities.index'))
        ->assertForbidden();
});

test('government opportunities stay limited to super administrators', function () {
    $salesLevel = UserLevel::query()->firstOrCreate([
        'name' => UserLevel::SUPER_SALES_MANAGER,
    ]);
    $salesLevel->forceFill([
        'permissions' => $salesLevel->defaultPermissions(),
    ])->save();
    $salesManager = User::factory()->create([
        'level_id' => $salesLevel->id,
        'role' => 'super_sales_manager',
    ]);
    $administrator = User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::ADMINISTRATOR])->id,
    ]);

    expect($salesManager->isSuperAdmin())->toBeFalse()
        ->and($salesManager->hasPermission('view-bids'))->toBeTrue()
        ->and($salesManager->can('view-government-opportunities'))->toBeFalse()
        ->and($administrator->can('view-government-opportunities'))->toBeFalse()
        ->and(samGovAdmin()->can('view-government-opportunities'))->toBeTrue();

    $this->actingAs($salesManager)
        ->get(route('admin.sam-gov.opportunities.index'))
        ->assertForbidden();

    $this->actingAs($administrator)
        ->get(route('admin.sam-gov.opportunities.index'))
        ->assertForbidden();
});
