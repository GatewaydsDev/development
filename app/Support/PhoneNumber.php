<?php

namespace App\Support;

class PhoneNumber
{
    public static function e164(?string $value): ?string
    {
        $raw = trim((string) $value);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($raw !== '' && str_starts_with($raw, '+')) {
            return strlen($digits) >= 10 && strlen($digits) <= 15 ? '+'.$digits : null;
        }

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+'.$digits;
        }

        return null;
    }

    public static function mask(?string $e164): string
    {
        $digits = preg_replace('/\D+/', '', (string) $e164) ?? '';
        $last = substr($digits, -4);

        return $last === '' ? '' : '***-***-'.$last;
    }

    public static function maskEmail(?string $email): string
    {
        $email = strtolower(trim((string) $email));

        if (! str_contains($email, '@')) {
            return '';
        }

        [$name, $domain] = explode('@', $email, 2);
        $visible = $name === '' ? '*' : substr($name, 0, 1);

        return $visible.'***@'.$domain;
    }
}
