<?php

/**
 * PHP 8.6 deprecates spl_object_hash(). Laravel 11 still calls it while
 * resolving closures, hashing once() callbacks, and registering closure
 * global scopes. Rewrite those calls to spl_object_id(), which is stable
 * for the life of the object and is not deprecated.
 */
if (! function_exists('patchPhp86SplObjectHash')) {
    function patchPhp86SplObjectHash(string $contents): string
    {
        $replacements = [
            'spl_object_hash($concrete)' => '(string) spl_object_id($concrete)',
            'spl_object_hash($argument)' => '(string) spl_object_id($argument)',
            'spl_object_hash($scope)' => '(string) spl_object_id($scope)',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $contents);
    }
}

if (! function_exists('patchPhp86SplObjectHashes')) {
    function patchPhp86SplObjectHashes(?string $root = null): void
    {
        $root ??= dirname(__DIR__);
        $files = [
            'vendor/laravel/framework/src/Illuminate/Container/Container.php',
            'vendor/laravel/framework/src/Illuminate/Support/Onceable.php',
            'vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasGlobalScopes.php',
        ];

        foreach ($files as $file) {
            $path = $root.'/'.$file;

            if (! is_file($path)) {
                continue;
            }

            $contents = file_get_contents($path);

            if ($contents === false) {
                continue;
            }

            $updated = patchPhp86SplObjectHash($contents);

            if ($updated !== $contents) {
                file_put_contents($path, $updated);
            }
        }
    }
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    patchPhp86SplObjectHashes();
}
