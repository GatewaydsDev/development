<?php

namespace App\Models\Concerns;

trait ResolvesLookupName
{
    public static function idFor(?string $name): ?int
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        $existing = static::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) static::query()->create(['name' => $name])->id;
    }
}
