<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class TakeoffOptionCache
{
    public static function version(string $name): string
    {
        try {
            return (string) Cache::get(self::key($name), '0');
        } catch (Throwable) {
            return '0';
        }
    }

    public static function bump(string $name): void
    {
        try {
            Cache::forever(self::key($name), now()->getTimestampMs().'-'.Str::lower(Str::random(6)));
        } catch (Throwable) {
            // The stored list expires after a minute even when this bump cannot be saved.
        }
    }

    private static function key(string $name): string
    {
        return 'takeoff.options.version.'.$name;
    }
}
