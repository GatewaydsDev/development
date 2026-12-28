<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class PortableView
{
    /**
     * MySQL keeps its views. SQLite keeps the test views. PostgreSQL uses the tables.
     */
    public static function sql(string $mysql, string $sqlite): ?string
    {
        return self::sqlFor(DB::getDriverName(), $mysql, $sqlite);
    }

    public static function sqlFor(string $driver, string $mysql, string $sqlite): ?string
    {
        return match ($driver) {
            'mysql', 'mariadb' => $mysql,
            'sqlite' => $sqlite,
            default => null,
        };
    }
}
