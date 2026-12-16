<?php

namespace App\Services\Database;

use App\Support\DatabaseEngine;

class DatabaseConfigWriter
{
    public function __construct(private EnvDatabaseFile $envFile) {}

    /**
     * @param  array<string, string>  $saved
     * @param  array{host: string, port: string, database: string, username: string, password: string}  $settings
     */
    public function save(string $path, array $saved, string $driver, array $settings): void
    {
        $driver = DatabaseEngine::normalize($driver);
        $current = strtolower($saved['DB_CONNECTION'] ?? '');
        $password = $settings['password'] !== '' ? $settings['password'] : $this->storedPassword($saved, $driver);
        $selected = [
            'host' => $settings['host'],
            'port' => $settings['port'],
            'database' => $settings['database'],
            'username' => $settings['username'],
            'password' => $password,
        ];
        $values = $this->engineValues($driver, $selected);

        if (in_array($current, DatabaseEngine::drivers(), true) && $current !== $driver) {
            $kept = $this->storedConnection($saved, $current);

            if ($kept['host'] !== '' || $kept['database'] !== '') {
                $values = [...$this->engineValues($current, $kept), ...$values];
            }
        }

        $values = [
            ...$values,
            'DB_CONNECTION' => $driver,
            'DB_HOST' => $selected['host'],
            'DB_PORT' => $selected['port'],
            'DB_DATABASE' => $selected['database'],
            'DB_USERNAME' => $selected['username'],
            'DB_PASSWORD' => $selected['password'],
            'DB_SSLMODE' => $driver === DatabaseEngine::PGSQL
                ? DatabaseEngine::sslMode($selected['host'])
                : ($saved['DB_SSLMODE'] ?? 'prefer'),
            'DB_SEARCH_PATH' => (($saved['DB_SEARCH_PATH'] ?? '') !== '') ? $saved['DB_SEARCH_PATH'] : 'public',
        ];

        if (array_key_exists('DB_URL', $saved)) {
            $values['DB_URL'] = '';
        }

        $this->envFile->write($path, $values);
    }

    /**
     * @param  array<string, string>  $saved
     * @return array{host: string, port: string, database: string, username: string}
     */
    public function visibleConnection(array $saved, string $driver, bool $active, array $live): array
    {
        if ($active) {
            return [
                'host' => (string) ($live['host'] ?? ''),
                'port' => (string) ($live['port'] ?? ''),
                'database' => (string) ($live['database'] ?? ''),
                'username' => (string) ($live['username'] ?? ''),
            ];
        }

        $stored = $this->storedConnection($saved, $driver);

        return [
            'host' => $stored['host'],
            'port' => $stored['port'],
            'database' => $stored['database'],
            'username' => $stored['username'],
        ];
    }

    /**
     * @param  array<string, string>  $saved
     * @param  array{host: string, port: string, database: string, username: string, password: string}  $connection
     * @return array<string, string>
     */
    private function engineValues(string $driver, array $connection): array
    {
        $prefix = $driver === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';

        return [
            $prefix.'_HOST' => $connection['host'],
            $prefix.'_PORT' => $connection['port'],
            $prefix.'_DATABASE' => $connection['database'],
            $prefix.'_USERNAME' => $connection['username'],
            $prefix.'_PASSWORD' => $connection['password'],
        ];
    }

    /**
     * @param  array<string, string>  $saved
     * @return array{host: string, port: string, database: string, username: string, password: string}
     */
    private function storedConnection(array $saved, string $driver): array
    {
        $prefix = $driver === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';
        $live = strtolower($saved['DB_CONNECTION'] ?? '') === $driver;
        $pick = function (string $suffix, string $activeKey) use ($saved, $prefix, $live): string {
            $stored = trim((string) ($saved[$prefix.'_'.$suffix] ?? ''));

            if ($stored !== '') {
                return $stored;
            }

            return $live ? trim((string) ($saved[$activeKey] ?? '')) : '';
        };

        return [
            'host' => $pick('HOST', 'DB_HOST'),
            'port' => $pick('PORT', 'DB_PORT'),
            'database' => $pick('DATABASE', 'DB_DATABASE'),
            'username' => $pick('USERNAME', 'DB_USERNAME'),
            'password' => $pick('PASSWORD', 'DB_PASSWORD'),
        ];
    }

    /**
     * @param  array<string, string>  $saved
     */
    private function storedPassword(array $saved, string $driver): string
    {
        return $this->storedConnection($saved, $driver)['password'];
    }
}
