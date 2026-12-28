<?php

namespace App\Support;

use DateTimeZone;

class UserTimezones
{
    /**
     * United States time zones shown on the user form, in display order.
     * Other IANA zones for the same region are aliases so an existing value still matches the row.
     *
     * @var list<array{id: string, name: string, offset: string, coverage: string, sort: int, aliases: list<string>}>
     */
    private const UNITED_STATES = [
        [
            'id' => 'America/New_York',
            'name' => 'Eastern (ET)',
            'offset' => 'UTC−5 / UTC−4',
            'coverage' => 'East Coast states (e.g., NY, FL, GA) and parts of the Midwest (e.g., OH, MI, most of IN)',
            'sort' => 1,
            'aliases' => [
                'America/Detroit',
                'America/Indiana/Indianapolis',
                'America/Indiana/Marengo',
                'America/Indiana/Petersburg',
                'America/Indiana/Vevay',
                'America/Indiana/Vincennes',
                'America/Indiana/Winamac',
                'America/Kentucky/Louisville',
                'America/Kentucky/Monticello',
            ],
        ],
        [
            'id' => 'America/Chicago',
            'name' => 'Central (CT)',
            'offset' => 'UTC−6 / UTC−5',
            'coverage' => 'Midwest and Gulf Coast (e.g., TX, IL, MN, LA, AL)',
            'sort' => 2,
            'aliases' => [
                'America/Indiana/Knox',
                'America/Indiana/Tell_City',
                'America/Menominee',
                'America/North_Dakota/Beulah',
                'America/North_Dakota/Center',
                'America/North_Dakota/New_Salem',
            ],
        ],
        [
            'id' => 'America/Denver',
            'name' => 'Mountain (MT)',
            'offset' => 'UTC−7 / UTC−6',
            'coverage' => 'Rocky Mountain states (e.g., CO, UT, NM, MT, WY, most of AZ)',
            'sort' => 3,
            'aliases' => [
                'America/Boise',
                'America/Phoenix',
            ],
        ],
        [
            'id' => 'America/Los_Angeles',
            'name' => 'Pacific (PT)',
            'offset' => 'UTC−8 / UTC−7',
            'coverage' => 'West Coast states (CA, WA, OR, NV, and northern ID)',
            'sort' => 4,
            'aliases' => [],
        ],
        [
            'id' => 'America/Anchorage',
            'name' => 'Alaska (AKT)',
            'offset' => 'UTC−9 / UTC−8',
            'coverage' => 'Nearly all of Alaska (excluding the western Aleutian Islands)',
            'sort' => 5,
            'aliases' => [
                'America/Juneau',
                'America/Metlakatla',
                'America/Nome',
                'America/Sitka',
                'America/Yakutat',
            ],
        ],
        [
            'id' => 'Pacific/Honolulu',
            'name' => 'Hawaii-Aleutian (HT)',
            'offset' => 'UTC−10 / UTC−9*',
            'coverage' => 'Hawaii and Alaska\'s Aleutian Islands west of 169°30′W',
            'sort' => 6,
            'aliases' => [
                'America/Adak',
            ],
        ],
    ];

    /**
     * Timezones already known to PHP, with the country that owns each one.
     * The United States list is the six standard zones above.
     *
     * @return list<array{id: string, country: string, country_code: string|null, city: string, label: string, offset: string|null, coverage: string|null, sort: int|null, aliases: list<string>}>
     */
    public static function choices(): array
    {
        $choices = [];

        foreach (DateTimeZone::listIdentifiers() as $id) {
            $preset = self::presetFor($id);

            if ($preset !== null && $preset['id'] !== $id) {
                continue;
            }

            $choice = self::describe($id);

            if ($preset === null && $choice['country_code'] === 'US') {
                continue;
            }

            if ($choice['id'] !== null) {
                $choices[] = $choice;
            }
        }

        usort($choices, function (array $left, array $right): int {
            $country = strcasecmp((string) $left['country'], (string) $right['country']);

            if ($country !== 0) {
                return $country;
            }

            if ($left['sort'] !== null && $right['sort'] !== null && $left['sort'] !== $right['sort']) {
                return $left['sort'] <=> $right['sort'];
            }

            return strcasecmp((string) $left['city'], (string) $right['city']);
        });

        return $choices;
    }

    /**
     * @return array{id: string|null, country: string|null, country_code: string|null, city: string|null, label: string|null, offset: string|null, coverage: string|null, sort: int|null, aliases: list<string>}
     */
    public static function describe(mixed $id): array
    {
        $empty = [
            'id' => null,
            'country' => null,
            'country_code' => null,
            'city' => null,
            'label' => null,
            'offset' => null,
            'coverage' => null,
            'sort' => null,
            'aliases' => [],
        ];

        $id = is_string($id) ? trim($id) : '';

        if ($id === '' || ! in_array($id, DateTimeZone::listIdentifiers(), true)) {
            return $empty;
        }

        $zone = new DateTimeZone($id);
        $location = $zone->getLocation();
        $code = is_array($location) ? strtoupper((string) ($location['country_code'] ?? '')) : '';
        $country = self::countryName($code);
        $countryCode = $code !== '' && $code !== '??' ? $code : null;
        $preset = self::presetFor($id);

        if ($preset !== null) {
            return [
                'id' => $id,
                'country' => self::countryName('US'),
                'country_code' => 'US',
                'city' => $preset['name'],
                'label' => self::countryName('US').' — '.$preset['name'],
                'offset' => $preset['offset'],
                'coverage' => $preset['coverage'],
                'sort' => $preset['sort'],
                'aliases' => $id === $preset['id'] ? $preset['aliases'] : [],
            ];
        }

        $city = str_replace('_', ' ', (string) str($id)->afterLast('/'));

        if ($city === '' || $city === $id) {
            $city = $id;
        }

        $comments = is_array($location) ? trim((string) ($location['comments'] ?? '')) : '';

        return [
            'id' => $id,
            'country' => $country,
            'country_code' => $countryCode,
            'city' => $city,
            'label' => $country.' — '.$city,
            'offset' => self::offsetLabel($zone),
            'coverage' => $comments !== '' ? $comments : $city,
            'sort' => null,
            'aliases' => [],
        ];
    }

    public static function normalize(mixed $id): ?string
    {
        return self::describe($id)['id'];
    }

    /**
     * @return array{id: string, name: string, offset: string, coverage: string, sort: int, aliases: list<string>}|null
     */
    private static function presetFor(string $id): ?array
    {
        foreach (self::UNITED_STATES as $zone) {
            if ($zone['id'] === $id || in_array($id, $zone['aliases'], true)) {
                return $zone;
            }
        }

        return null;
    }

    private static function offsetLabel(DateTimeZone $zone): string
    {
        $year = date('Y');
        $transitions = $zone->getTransitions(
            strtotime($year.'-01-01 UTC'),
            strtotime($year.'-12-31 23:59:59 UTC'),
        );
        $standard = null;
        $daylight = null;

        foreach ($transitions as $transition) {
            if (! empty($transition['isdst'])) {
                $daylight = (int) $transition['offset'];
            } else {
                $standard = (int) $transition['offset'];
            }
        }

        if ($standard === null) {
            $standard = $zone->getOffset(new \DateTimeImmutable('now', $zone));
        }

        $standardLabel = self::formatOffset($standard);

        if ($daylight === null || $daylight === $standard) {
            return $standardLabel;
        }

        return $standardLabel.' / '.self::formatOffset($daylight);
    }

    private static function formatOffset(int $seconds): string
    {
        $sign = $seconds < 0 ? '−' : '+';
        $seconds = abs($seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($minutes === 0) {
            return 'UTC'.$sign.$hours;
        }

        return sprintf('UTC%s%d:%02d', $sign, $hours, $minutes);
    }

    private static function countryName(string $code): string
    {
        if ($code === '' || $code === '??') {
            return 'Universal';
        }

        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, 'en');

            if (is_string($name) && $name !== '' && ! str_starts_with($name, '-')) {
                return $name;
            }
        }

        return $code;
    }
}
