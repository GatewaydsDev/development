<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ClientPaymentViews
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
            ['client_payment_listing'],
        ) !== null;
    }

    public static function table(string $base): string
    {
        if (! self::available()) {
            return $base;
        }

        return match ($base) {
            'client_payment_methods' => 'client_payment_method_records',
            'client_payments' => 'client_payment_records',
            'client_payment_terms' => 'client_payment_term_records',
            default => $base,
        };
    }
}
