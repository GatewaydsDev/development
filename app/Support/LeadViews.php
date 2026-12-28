<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class LeadViews
{
    public static function available(): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            return false;
        }

        static $ready = null;

        if ($ready !== null) {
            return $ready;
        }

        $schema = DB::getDriverName() === 'pgsql'
            ? 'current_schema()'
            : 'database()';

        return $ready = DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = '.$schema.' and table_name = ? limit 1',
            ['lead_listing'],
        ) !== null;
    }

    public static function table(string $base): string
    {
        if (! self::available()) {
            return $base;
        }

        return match ($base) {
            'leads' => 'lead_records',
            default => $base,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function json(mixed $value): array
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
}
