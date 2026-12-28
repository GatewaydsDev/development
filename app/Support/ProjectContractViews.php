<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ProjectContractViews
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
            ['project_contract_listing'],
        ) !== null;
    }

    public static function table(string $base): string
    {
        if (! self::available() || $base !== 'project_contracts') {
            return $base;
        }

        return 'project_contract_records';
    }
}
