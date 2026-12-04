<?php

use App\Exceptions\SamGovException;
use App\Exceptions\SamGovQuotaException;
use App\Services\SamGov\SamGovApiService;
use App\Services\SamGov\SamGovQuota;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Cache::flush();
    config([
        'services.sam_gov.url' => 'https://api.sam.gov/opportunities/v2/search',
        'services.sam_gov.api_key' => 'test-sam-key',
        'services.sam_gov.timeout' => 5,
        'services.sam_gov.retry_times' => 1,
        'services.sam_gov.retry_sleep_ms' => 0,
    ]);
});

test('a sam.gov search sends the key only from the server and returns the payload', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/opportunities/v2/search*' => Http::response([
            'totalRecords' => 1,
            'opportunitiesData' => [
                ['title' => 'Door replacement', 'noticeId' => 'notice-1'],
            ],
        ]),
    ]);

    $result = app(SamGovApiService::class)->searchOpportunities([
        'postedFrom' => '2026-12-01',
        'postedTo' => '12/02/2026',
        'state' => 'va',
        'title' => 'door',
    ]);

    expect($result['opportunitiesData'][0]['noticeId'])->toBe('notice-1');

    Http::assertSent(function ($request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.sam.gov/opportunities/v2/search?')
            && ($query['api_key'] ?? null) === 'test-sam-key'
            && ($query['postedFrom'] ?? null) === '12/01/2026'
            && ($query['postedTo'] ?? null) === '12/02/2026'
            && ($query['state'] ?? null) === 'VA'
            && ($query['title'] ?? null) === 'door'
            && (int) ($query['limit'] ?? 0) === 10
            && (int) ($query['offset'] ?? -1) === 0;
    });
});

test('a posted date range longer than one year is rejected before calling sam.gov', function () {
    Http::preventStrayRequests();
    Http::fake();

    expect(fn () => app(SamGovApiService::class)->searchOpportunities([
        'postedFrom' => '2024-01-01',
        'postedTo' => '2025-01-02',
    ]))->toThrow(ValidationException::class);

    Http::assertNothingSent();
});

test('a limit above 1000 is rejected', function () {
    Http::fake();

    expect(fn () => app(SamGovApiService::class)->searchOpportunities([
        'postedFrom' => '2026-12-01',
        'postedTo' => '2026-12-02',
        'limit' => 1001,
    ]))->toThrow(ValidationException::class);
});

test('an unauthorized sam.gov response does not reveal the api key', function () {
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'errorMessage' => 'Invalid key SAM-aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee at https://api.sam.gov/opportunities/v2/search?api_key=test-sam-key',
        ], 401),
    ]);

    try {
        app(SamGovApiService::class)->searchOpportunities([
            'postedFrom' => '2026-12-01',
            'postedTo' => '2026-12-02',
        ]);
        $this->fail('The unauthorized response should fail.');
    } catch (SamGovException $exception) {
        expect($exception->status)->toBe(401)
            ->and($exception->getMessage())->toContain('SAM.gov rejected the API key.')
            ->and($exception->getMessage())->not->toContain('test-sam-key')
            ->and($exception->getMessage())->not->toContain('api_key=')
            ->and($exception->getMessage())->not->toContain('SAM-aaaaaaaa');
    }
});

test('a daily sam.gov quota error is stored, logged by status, and not retried', function () {
    config(['services.sam_gov.retry_times' => 3]);
    $logged = [];
    Log::listen(function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event;
    });
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'message' => 'Message throttled out',
        ], 429),
    ]);

    $search = fn () => app(SamGovApiService::class)->searchOpportunities([
        'postedFrom' => '2026-12-01',
        'postedTo' => '2026-12-02',
    ]);

    expect($search)->toThrow(SamGovQuotaException::class, 'Daily API request limit was reached. Try again later. Message throttled out.');
    expect($search)->toThrow(SamGovQuotaException::class);

    Http::assertSentCount(1);
    $statusLog = collect($logged)->first(fn (MessageLogged $event): bool => $event->level === 'warning' && ($event->context['status'] ?? null) === 429);
    expect($statusLog)->not->toBeNull()
        ->and($statusLog->message)->not->toContain('test-sam-key')
        ->and(json_encode($statusLog->context))->not->toContain('test-sam-key')
        ->and(json_encode($statusLog->context))->not->toContain('api_key');
});

test('a rate limit response is retried with backoff and a daily quota is not', function () {
    config(['services.sam_gov.retry_times' => 2, 'services.sam_gov.retry_sleep_ms' => 0]);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sam.gov/*' => Http::sequence()
            ->push(['message' => 'Too Many Requests'], 429)
            ->push([
                'totalRecords' => 1,
                'opportunitiesData' => [
                    ['title' => 'Door replacement', 'noticeId' => 'notice-1'],
                ],
            ]),
    ]);

    $result = app(SamGovApiService::class)->searchOpportunities([
        'postedFrom' => '2026-12-01',
        'postedTo' => '2026-12-02',
        'status' => 'archived',
        'typeOfSetAside' => 'SBA',
    ]);

    expect($result['opportunitiesData'][0]['noticeId'])->toBe('notice-1');
    Http::assertSentCount(2);
    Http::assertSent(function ($request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return ! array_key_exists('status', $query)
            && ! array_key_exists('typeOfSetAside', $query);
    });
});

test('a server error is still retried and is not stored as a daily quota', function () {
    config(['services.sam_gov.retry_times' => 2, 'services.sam_gov.retry_sleep_ms' => 0]);
    Http::fake([
        'https://api.sam.gov/*' => Http::response(['message' => 'unavailable'], 500),
    ]);

    expect(fn () => app(SamGovApiService::class)->searchOpportunities([
        'postedFrom' => '2026-12-01',
        'postedTo' => '2026-12-02',
    ]))->toThrow(SamGovException::class);

    Http::assertSentCount(2);
    expect(app(SamGovQuota::class)->status()['exhausted'])->toBeFalse();
});

test('the connection command reports one returned opportunity', function () {
    Http::fake([
        'https://api.sam.gov/*' => Http::response([
            'totalRecords' => 8,
            'opportunitiesData' => [
                ['title' => 'Door replacement', 'noticeId' => 'notice-1'],
            ],
        ]),
    ]);

    $this->artisan('samgov:test-connection')
        ->expectsOutputToContain('SAM.gov connection succeeded.')
        ->expectsOutputToContain('Records returned: 1')
        ->expectsOutputToContain('Title: Door replacement')
        ->expectsOutputToContain('Notice ID: notice-1')
        ->assertSuccessful();
});

test('the connection command stops when the api key is missing', function () {
    config(['services.sam_gov.api_key' => '']);
    Http::preventStrayRequests();
    Http::fake();

    $this->artisan('samgov:test-connection')
        ->expectsOutputToContain('Set SAM_GOV_API_KEY')
        ->assertFailed();

    Http::assertNothingSent();
});
