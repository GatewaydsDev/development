<?php

namespace App\Support;

class SystemUseNotice
{
    public const TEXT = 'Authorized use only. Gateway Door Systems LLC may monitor sign-in and workspace activity. Do not continue if you are not authorized.';

    public static function text(): string
    {
        $configured = trim((string) config('security.system_use_notice'));

        return $configured !== '' ? $configured : self::TEXT;
    }
}
