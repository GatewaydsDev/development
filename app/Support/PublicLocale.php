<?php

namespace App\Support;

use Illuminate\Http\Request;

class PublicLocale
{
    public static function current(?Request $request = null): string
    {
        $path = self::path($request);

        return $path === '/es' || str_starts_with($path, '/es/') ? 'es' : 'en';
    }

    public static function strip(string $path): string
    {
        $normalized = '/'.ltrim($path, '/');

        if ($normalized === '/es') {
            return '/';
        }

        if (str_starts_with($normalized, '/es/')) {
            $stripped = substr($normalized, 3);

            return $stripped === '' ? '/' : $stripped;
        }

        return $normalized === '' ? '/' : $normalized;
    }

    public static function url(string $path, ?string $locale = null): string
    {
        $locale ??= self::current();
        $stripped = self::strip($path);

        if ($locale === 'es') {
            $stripped = $stripped === '/' ? '/es' : '/es'.$stripped;
        }

        return url($stripped);
    }

    public static function routeName(?string $name): ?string
    {
        if (! is_string($name) || $name === '') {
            return null;
        }

        return str_starts_with($name, 'es.') ? substr($name, 3) : $name;
    }

    public static function path(?Request $request = null): string
    {
        $request ??= request();
        $path = '/'.ltrim($request->path(), '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
