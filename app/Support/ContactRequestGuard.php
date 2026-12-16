<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class ContactRequestGuard
{
    public static function issue(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    public static function accepted(mixed $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $issued = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        $age = now()->getTimestamp() - $issued;

        return $age >= 2 && $age <= 60 * 60 * 6;
    }
}
