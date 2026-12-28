<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ScannerViews
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= self::viewExists('addendum_reading_listing');
    }

    /**
     * Updatable one-table views used for create, update, and delete.
     */
    public static function table(string $base): string
    {
        if (! self::available() || ! isset(self::recordViews()[$base])) {
            return $base;
        }

        return self::recordViews()[$base];
    }

    /**
     * @return array<string, string>
     */
    public static function recordViews(): array
    {
        return [
            'addendum_readings' => 'addendum_reading_records',
            'addendum_quotation_links' => 'addendum_quotation_link_records',
            'scanner_saved_keywords' => 'scanner_saved_keyword_records',
        ];
    }

    private static function viewExists(string $name): bool
    {
        return DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
            [$name],
        ) !== null;
    }
}
