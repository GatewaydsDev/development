<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProductViews
{
    public static function ready(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= Schema::hasTable('product_door_overview');
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public static function forProducts(array $ids): array
    {
        if ($ids === [] || ! self::ready()) {
            return [];
        }

        return DB::table('product_door_overview')
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => self::row($row)])
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        if (! self::ready()) {
            return null;
        }

        $row = DB::table('product_door_overview')->where('id', $id)->first();

        return $row ? self::row($row) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'stc_rating' => $row->stc_rating,
            'ada' => $row->ada === null ? null : (bool) $row->ada,
            'fire_label' => $row->fire_label,
            'thickness' => $row->thickness,
            'sku' => $row->sku,
            'abbreviation' => $row->abbreviation,
            'configurations' => self::names($row->configurations),
            'frames' => self::names($row->frames),
            'panels' => self::names($row->panels),
            'finishes' => self::names($row->finishes),
            'hinges' => self::names($row->hinges),
            'sound_seals' => self::names($row->sound_seals),
            'vision_lights' => self::names($row->vision_lights),
            'thresholds' => self::names($row->thresholds),
            'handings' => self::names($row->handings),
            'constructions' => self::names($row->constructions),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private static function names(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($value)) {
            return [];
        }

        $names = [];

        foreach ($value as $item) {
            if (! is_array($item) || ! isset($item['id'])) {
                continue;
            }

            $names[] = [
                'id' => (int) $item['id'],
                'name' => (string) ($item['name'] ?? ''),
            ];
        }

        return $names;
    }
}
