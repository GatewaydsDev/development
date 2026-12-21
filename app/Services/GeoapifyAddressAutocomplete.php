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

        $cacheKey = 'address-autocomplete:v2:'.sha1(mb_strtolower($query));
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

            $state = trim((string) ($row['state_code'] ?? $row['state'] ?? ''));

            if (strlen($state) > 2) {
                $state = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $state) ?? '', 0, 2));
            } else {
                $state = strtoupper($state);
            }

            $street = $this->streetLine($row);
            $city = trim((string) ($row['city'] ?? $row['town'] ?? $row['village'] ?? ''));
            $postcode = trim((string) ($row['postcode'] ?? ''));
            $country = trim((string) ($row['country'] ?? ''));
            $label = $this->formatLabel($street, $city, $state, $postcode, $country, trim((string) ($row['formatted'] ?? '')));

            if ($label === '') {
                continue;
            }

            $items[] = [
                'label' => $label,
                'address_line1' => $street !== '' ? $street : $label,
                'city' => $city,
                'state' => $state,
                'postcode' => $postcode,
                'country' => $country,
                'lat' => isset($row['lat']) && is_numeric($row['lat']) ? (float) $row['lat'] : null,
                'lon' => isset($row['lon']) && is_numeric($row['lon']) ? (float) $row['lon'] : null,
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function streetLine(array $row): string
    {
        $houseNumber = trim((string) ($row['housenumber'] ?? ''));
        $street = trim((string) ($row['street'] ?? ''));
        $line1 = trim((string) ($row['address_line1'] ?? ''));

        if ($houseNumber !== '' && $street !== '') {
            return $houseNumber.' '.$street;
        }

        if ($line1 !== '') {
            return $this->houseNumberFirst($line1, $houseNumber);
        }

        if ($houseNumber !== '' && $street === '') {
            return $houseNumber;
        }

        return $street;
    }

    private function houseNumberFirst(string $line, string $houseNumber): string
    {
        if ($houseNumber !== '' && preg_match('/^'.preg_quote($houseNumber, '/').'\b/u', $line) !== 1) {
            $withoutTrailingNumber = trim((string) preg_replace('/[,\s]+'.preg_quote($houseNumber, '/').'\s*$/u', '', $line));

            if ($withoutTrailingNumber !== '' && $withoutTrailingNumber !== $line) {
                return $houseNumber.' '.$withoutTrailingNumber;
            }

            if (! str_contains($line, $houseNumber)) {
                return $houseNumber.' '.$line;
            }
        }

        if (preg_match('/^(.+?),\s*(\d+[A-Za-z]?(?:-\d+[A-Za-z]?)?)$/u', $line, $matches) === 1) {
            return $matches[2].' '.$matches[1];
        }

        return $line;
    }

    private function formatLabel(string $street, string $city, string $state, string $postcode, string $country, string $fallback): string
    {
        $region = trim($state.($postcode !== '' ? ' '.$postcode : ''));
        $label = implode(', ', array_values(array_filter([$street, $city, $region], fn (string $part): bool => $part !== '')));

        if ($country !== '' && ! in_array(mb_strtolower($country), ['united states', 'united states of america', 'usa', 'us'], true)) {
            $label = implode(', ', array_values(array_filter([$label, $country], fn (string $part): bool => $part !== '')));
        }

        return $label !== '' ? $label : $fallback;
    }
}
