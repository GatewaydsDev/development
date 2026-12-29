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
        return is_file(storage_path('framework/down'))
            || is_file(storage_path('framework/maintenance.php'))
            || is_file(self::flagPath());
    }

    public static function version(): string
    {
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
}
