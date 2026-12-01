<?php

namespace App\Support;

use App\Models\TaxState;
use Illuminate\Support\Facades\DB;

class ProductViews
{
    public static function ready(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        if ($ready !== null) {
            return $ready;
        }

        return $ready = self::source() !== null;
    }

    private static function source(): ?string
    {
        foreach (['product_secure_overview', 'product_door_overview'] as $name) {
            $found = DB::select(
                'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
                [DB::getDatabaseName(), $name],
            );

            if ($found !== []) {
                return $name;
            }
        }

        return null;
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

        $source = self::source();

        if ($source === null) {
            return [];
        }

        return DB::table($source)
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

        $source = self::source();

        if ($source === null) {
            return null;
        }

        $row = DB::table($source)->where('id', $id)->first();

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
            'parts' => self::parts($row->parts ?? null),
            'doors' => self::parts($row->doors ?? null),
            'state_prices' => self::statePrices($row->state_prices ?? null),
            'operations' => self::operations($row->operations ?? null),
            'created_by_name' => $row->created_by_name ?? null,
            'updated_by_name' => $row->updated_by_name ?? null,
            'created_on' => $row->created_on ?? null,
            'updated_on' => $row->updated_on ?? null,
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

    /**
     * @return list<array<string, mixed>>
     */
    private static function parts(mixed $value): array
    {
        $rows = [];

        foreach (self::items($value) as $item) {
            $rows[] = [
                'id' => (int) $item['id'],
                'name' => (string) ($item['name'] ?? ''),
                'abbreviation' => $item['abbreviation'] ?? null,
                'description' => $item['description'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function statePrices(mixed $value): array
    {
        $rows = [];

        foreach (self::items($value) as $item) {
            $taxState = is_array($item['tax_state'] ?? null) ? $item['tax_state'] : null;
            $rows[] = [
                'id' => isset($item['id']) ? (int) $item['id'] : null,
                'tax_state_id' => isset($item['tax_state_id']) ? (int) $item['tax_state_id'] : null,
                'tax_state' => $taxState ? [
                    'id' => (int) ($taxState['id'] ?? 0),
                    'name' => (string) ($taxState['name'] ?? ''),
                    'abbreviation' => TaxState::abbreviationFor((string) ($taxState['name'] ?? '')),
                    'rate' => isset($taxState['rate']) ? (float) $taxState['rate'] : null,
                ] : null,
                'tax_rate' => isset($item['tax_rate']) ? (float) $item['tax_rate'] : null,
                'price' => $item['price'] ?? null,
                'markup_percent' => $item['markup_percent'] ?? null,
                'min_markup_percent' => $item['min_markup_percent'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function operations(mixed $value): array
    {
        $rows = [];

        foreach (self::items($value) as $item) {
            $rows[] = [
                'id' => (int) ($item['id'] ?? 0),
                'operation' => (string) ($item['operation'] ?? ''),
                'user_id' => isset($item['user_id']) ? (int) $item['user_id'] : null,
                'user_name' => $item['user_name'] ?? null,
                'happened_on' => $item['happened_on'] ?? null,
            ];
        }

        usort($rows, fn (array $left, array $right): int => $left['id'] <=> $right['id']);

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, fn (mixed $item): bool => is_array($item) && isset($item['id'])));
    }
}
