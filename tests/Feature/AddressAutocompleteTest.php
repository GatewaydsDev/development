<?php

use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function addressUser(): User
{
    return User::factory()->create([
        'level_id' => UserLevel::firstOrCreate(['name' => UserLevel::SUPER_ADMIN])->id,
    ]);
}

test('guests can request address autocomplete for the public contact form', function () {
    config(['services.geoapify.key' => '']);

    $this->getJson('/api/address/autocomplete?q=Newark')
        ->assertOk()
        ->assertExactJson(['items' => []]);
});

test('address autocomplete returns normalized geoapify suggestions', function () {
    config(['services.geoapify.key' => 'test-geoapify-key']);
    Cache::flush();

    Http::fake([
        'api.geoapify.com/*' => Http::response([
            'results' => [
                [
                    'formatted' => '100 Secure Way, Newark, NJ 07102, United States',
                    'address_line1' => '100 Secure Way',
                    'city' => 'Newark',
                    'state_code' => 'NJ',
                    'postcode' => '07102',
                    'country' => 'United States',
                    'lat' => 40.7357,
                    'lon' => -74.1724,
                ],
            ],
        ]),
    ]);

    $this->actingAs(addressUser())
        ->getJson('/api/address/autocomplete?q=100 Secure Way')
        ->assertOk()
        ->assertJsonPath('items.0.label', '100 Secure Way, Newark, NJ 07102, United States')
        ->assertJsonPath('items.0.address_line1', '100 Secure Way')
        ->assertJsonPath('items.0.city', 'Newark')
        ->assertJsonPath('items.0.state', 'NJ')
        ->assertJsonPath('items.0.postcode', '07102')
        ->assertJsonPath('items.0.country', 'United States')
        ->assertJsonPath('items.0.lat', 40.7357)
        ->assertJsonPath('items.0.lon', -74.1724);

    Http::assertSentCount(1);

    $this->actingAs(addressUser())
        ->getJson('/api/address/autocomplete?q=100 Secure Way')
        ->assertOk()
        ->assertJsonPath('items.0.city', 'Newark');

    Http::assertSentCount(1);
});

test('address autocomplete falls back to an empty list when geoapify fails', function () {
    config(['services.geoapify.key' => 'test-geoapify-key']);
    Cache::flush();

    Http::fake([
        'api.geoapify.com/*' => Http::response(['message' => 'unavailable'], 503),
    ]);

    $this->actingAs(addressUser())
        ->getJson('/api/address/autocomplete?q=Newark warehouse')
        ->assertOk()
        ->assertExactJson(['items' => []]);
});

test('address autocomplete stays quiet when the geoapify key is missing', function () {
    config(['services.geoapify.key' => '']);
    Http::fake();

    $this->actingAs(addressUser())
        ->getJson('/api/address/autocomplete?q=Newark warehouse')
        ->assertOk()
        ->assertExactJson(['items' => []]);

    Http::assertNothingSent();
});
