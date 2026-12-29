<?php

namespace App\Support;

class AppDeployStatus
{
    public static function flagPath(): string
    {
        return storage_path('app/deploying.flag');
    }

    public static function versionPath(): string
    {
        return storage_path('app/app-version.json');
    }

    public static function updating(): bool
    {
        if (
            is_file(storage_path('framework/down'))
            || is_file(storage_path('framework/maintenance.php'))
            || is_file(self::flagPath())
            || is_file(base_path('.git/index.lock'))
        ) {
            return true;
        }

        return app()->environment('production')
            && ! is_file(public_path('build/manifest.json'));
    }

    public static function version(): string
    {
        $parts = [];
        $git = self::gitVersion();

        if ($git !== '') {
            $parts[] = $git;
        }

        $manifest = public_path('build/manifest.json');

        if (is_file($manifest)) {
            $hash = sha1_file($manifest);

            if (is_string($hash) && $hash !== '') {
                $parts[] = substr($hash, 0, 8);
            }
        }

        if ($parts !== []) {
            return implode('-', $parts);
        }

        $path = self::versionPath();

        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);

            if (is_array($decoded)) {
                $version = trim((string) ($decoded['version'] ?? ''));

                if ($version !== '') {
                    return $version;
                }
            }
        }

        $configured = trim((string) config('app.version', ''));

        return $configured !== '' ? $configured : 'dev';
    }

    /**
     * @return array{updating: bool, version: string}
     */
    public static function payload(): array
    {
        return [
            'updating' => self::updating(),
            'version' => self::version(),
        ];
    }

    private static function gitVersion(): string
    {
        $headPath = base_path('.git/HEAD');

        if (! is_file($headPath)) {
            return '';
        }

        $head = trim((string) file_get_contents($headPath));

        if ($head === '') {
            return '';
        }

        if (str_starts_with($head, 'ref:')) {
            $ref = trim(substr($head, 4));
            $refPath = base_path('.git/'.$ref);

            if (is_file($refPath)) {
                $head = trim((string) file_get_contents($refPath));
            } else {
                $head = self::packedRef($ref);
            }
        }

        return preg_match('/^[0-9a-f]{7,40}$/i', $head) === 1
            ? strtolower(substr($head, 0, 7))
            : '';
    }

    private static function packedRef(string $ref): string
    {
        $packed = base_path('.git/packed-refs');

        if (! is_file($packed)) {
            return '';
        }

        foreach (file($packed, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '^')) {
                continue;
            }

            [$hash, $name] = array_pad(explode(' ', $line, 2), 2, '');

            if ($name === $ref) {
                return $hash;
            }
        }

        return '';
    }
}
