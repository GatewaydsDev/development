<?php

/**
 * PHP 8.6 warns, at class load, when a SessionHandlerInterface class has no
 * create_sid() or validateId(). Laravel turns that warning into an exception,
 * so every request fails. Laravel 11 will not ship these methods.
 */
if (! function_exists('patchPhp86SessionHandler')) {
    function patchPhp86SessionHandler(string $contents, string $validateId): string
    {
        if (str_contains($contents, 'function create_sid(')) {
            return $contents;
        }

        $close = <<<'PHP'
    public function close(): bool
    {
        return true;
    }
PHP;

        $methods = <<<PHP
    public function create_sid(): string
    {
        return session_create_id() ?: throw new \\RuntimeException('Unable to create a session ID.');
    }

    public function validateId(\$id): bool
    {
        {$validateId}
    }
PHP;

        if (! str_contains($contents, $close)) {
            return $contents;
        }

        return str_replace($close, $close."\n\n".$methods, $contents);
    }
}

if (! function_exists('patchPhp86SessionHandlers')) {
    function patchPhp86SessionHandlers(?string $root = null): void
    {
        $root ??= dirname(__DIR__);
        $directory = $root.'/vendor/laravel/framework/src/Illuminate/Session';
        $handlers = [
            'ArraySessionHandler.php' => 'return isset($this->storage[$id]);',
            'CacheBasedSessionHandler.php' => 'return $this->cache->has($id);',
            'CookieSessionHandler.php' => 'return $this->request->cookies->has($id);',
            'DatabaseSessionHandler.php' => 'return ! is_null($this->getQuery()->find($id));',
            'FileSessionHandler.php' => 'return $this->files->isFile($this->path.\'/\'.$id);',
            'NullSessionHandler.php' => 'return true;',
        ];

        foreach ($handlers as $file => $validateId) {
            $path = $directory.'/'.$file;

            if (! is_file($path)) {
                continue;
            }

            $contents = file_get_contents($path);

            if ($contents === false) {
                continue;
            }

            $updated = patchPhp86SessionHandler($contents, $validateId);

            if ($updated !== $contents) {
                file_put_contents($path, $updated);
            }
        }
    }
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    patchPhp86SessionHandlers();
}
