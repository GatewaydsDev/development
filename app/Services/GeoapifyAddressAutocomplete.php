<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeoapifyAddressAutocomplete
{
    /**
     * @return list<array{label: string, address_line1: string, city: string, state: string, postcode: string, country: string, lat: float|null, lon: float|null}>
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 3) {
            return [];
        }

        $key = trim((string) config('services.geoapify.key'));

        if ($key === '') {
            return [];
        }

        $cacheKey = 'address-autocomplete:'.sha1(mb_strtolower($query));
        $ttl = max(60, (int) config('services.geoapify.cache_seconds', 600));

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()
                ->withOptions(['version' => 2.0])
                ->connectTimeout(2)
                ->timeout(max(2, (int) config('services.geoapify.timeout', 6)))
                ->get('https://api.geoapify.com/v1/geocode/autocomplete', [
                    'text' => $query,
                    'format' => 'json',
                    'limit' => 5,
                    'bias' => 'countrycode:us',
                    'apiKey' => $key,
                ]);
        } catch (ConnectionException|Throwable) {
            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        $items = $this->normalize($response->json());
        Cache::put($cacheKey, $items, $ttl);

        return $items;
    }

    /**
     * @return list<array{label: string, address_line1: string, city: string, state: string, postcode: string, country: string, lat: float|null, lon: float|null}>
     */
    private function normalize(mixed $payload): array
    {
        $rows = [];

        if (is_array($payload) && isset($payload['results']) && is_array($payload['results'])) {
            $rows = $payload['results'];
        } elseif (is_array($payload) && isset($payload['features']) && is_array($payload['features'])) {
            $rows = array_map(
                fn (mixed $feature): mixed => is_array($feature) ? ($feature['properties'] ?? []) : [],
                $payload['features'],
            );
        }

        $items = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $label = trim((string) ($row['formatted'] ?? $row['address_line1'] ?? ''));

            if ($label === '') {
                continue;
            }

            $state = trim((string) ($row['state_code'] ?? $row['state'] ?? ''));

            if (strlen($state) > 2) {
                $state = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $state) ?? '', 0, 2));
            } else {
                $state = strtoupper($state);
            }

            $items[] = [
                'label' => $label,
                'address_line1' => trim((string) ($row['address_line1'] ?? $row['street'] ?? '')),
                'city' => trim((string) ($row['city'] ?? $row['town'] ?? $row['village'] ?? '')),
                'state' => $state,
                'postcode' => trim((string) ($row['postcode'] ?? '')),
                'country' => trim((string) ($row['country'] ?? '')),
                'lat' => isset($row['lat']) && is_numeric($row['lat']) ? (float) $row['lat'] : null,
                'lon' => isset($row['lon']) && is_numeric($row['lon']) ? (float) $row['lon'] : null,
            ];
        }

        return $items;
    }
}
