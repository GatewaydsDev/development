<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductType;
use App\Models\TaxState;
use Illuminate\Support\Facades\DB;

class ProductCatalogOptions
{
    private static ?bool $available = null;

    /**
     * Dropdown lists for the product screens, read from one MySQL view.
     *
     * @return array<string, mixed>|null
     */
    public static function lists(): ?array
    {
        if (self::$available === false || DB::getDriverName() !== 'mysql') {
            return null;
        }

        if (self::$available === null) {
            $found = DB::select(
                'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
                [DB::getDatabaseName(), 'product_catalog_options'],
            );
            self::$available = $found !== [];

            if (! self::$available) {
                return null;
            }
        }

        $row = DB::selectOne('select * from product_catalog_options');

        if ($row === null) {
            return null;
        }

        return [
            'categories' => self::records(self::items($row->categories ?? null), ['id', 'name']),
            'subcategories' => self::records(self::items($row->subcategories ?? null), [
                'id',
                'name',
                'product_category_id',
                'kind',
            ]),
            'types' => array_map(function (array $type): array {
                $name = (string) ($type['name'] ?? '');

                return [
                    'id' => (int) ($type['id'] ?? 0),
                    'name' => $name,
                    'allows_parts' => (bool) ($type['allows_parts'] ?? false),
                    'kind' => ProductType::kindFromName($name),
                ];
            }, self::items($row->types ?? null)),
            'models' => self::records(self::items($row->models ?? null), ['id', 'name', 'product_id']),
            'manufacturers' => self::records(self::items($row->manufacturers ?? null), ['id', 'name']),
            'thicknesses' => self::names($row->thicknesses ?? null),
            'sciStandards' => self::names($row->sci_standards ?? null),
            'camLiftHinges' => self::names($row->cam_lift_hinges ?? null),
            'stcRatings' => self::names($row->stc_ratings ?? null),
            'fireLabels' => self::names($row->fire_labels ?? null),
            'frames' => self::records(self::items($row->frames ?? null), ['id', 'name']),
            'panels' => self::records(self::items($row->panels ?? null), ['id', 'name']),
            'finishes' => self::records(self::items($row->finishes ?? null), ['id', 'name']),
            'hinges' => self::records(self::items($row->hinges ?? null), ['id', 'name']),
            'soundSeals' => self::records(self::items($row->sound_seals ?? null), ['id', 'name']),
            'visionLights' => self::records(self::items($row->vision_lights ?? null), ['id', 'name']),
            'thresholds' => self::records(self::items($row->thresholds ?? null), ['id', 'name']),
            'configurations' => self::records(self::items($row->configurations ?? null), ['id', 'name']),
            'handings' => self::records(self::items($row->handings ?? null), ['id', 'name']),
            'constructions' => self::records(self::items($row->constructions ?? null), ['id', 'name']),
            'glassTypes' => self::records(self::items($row->glass_types ?? null), ['id', 'name']),
            'glazingTypes' => self::records(self::items($row->glazing_types ?? null), ['id', 'name']),
            'seals' => self::records(self::items($row->seals ?? null), ['id', 'name']),
            'parts' => array_map(fn (array $part): array => [
                'id' => (int) ($part['id'] ?? 0),
                'name' => (string) ($part['name'] ?? ''),
                'abbreviation' => $part['abbreviation'] ?? null,
                'description' => $part['description'] ?? null,
                'kind' => Product::KIND_PART,
            ], self::items($row->parts ?? null)),
            'taxStates' => array_map(function (array $state): array {
                $name = (string) ($state['name'] ?? '');

                return [
                    'id' => (int) ($state['id'] ?? 0),
                    'name' => $name,
                    'abbreviation' => TaxState::abbreviationFor($name),
                    'rate' => ($state['rate'] ?? null) === null ? null : (float) $state['rate'],
                ];
            }, self::items($row->tax_states ?? null)),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function items(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $value): array
    {
        return array_values(array_map(
            fn (mixed $name): string => (string) $name,
            self::items($value),
        ));
    }

    /**
     * @param  list<mixed>  $rows
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private static function records(array $rows, array $keys): array
    {
        return array_map(function (mixed $row) use ($keys): array {
            $row = is_array($row) ? $row : [];
            $record = [];

            foreach ($keys as $key) {
                $value = $row[$key] ?? null;
                $record[$key] = str_ends_with($key, 'id') && $value !== null
                    ? (int) $value
                    : $value;
            }

            return $record;
        }, $rows);
    }
}
