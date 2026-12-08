<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class LeadViews
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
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
            'lead_senders' => 'lead_sender_records',
            default => $base,
        };
    }
}
