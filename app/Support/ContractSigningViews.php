<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ContractSigningViews
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
            ['contract_signing_listing'],
        ) !== null;
    }

    public static function table(string $base): string
    {
        if (! self::available() || $base !== 'contract_signings') {
            return $base;
        }

        return 'contract_signing_records';
    }
}
