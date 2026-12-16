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
        $snapshot = [];

        if (in_array($current, DatabaseEngine::drivers(), true)) {
            $prefix = $current === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';
            $snapshot = [
                $prefix.'_HOST' => $saved['DB_HOST'] ?? '',
                $prefix.'_PORT' => $saved['DB_PORT'] ?? '',
                $prefix.'_DATABASE' => $saved['DB_DATABASE'] ?? '',
                $prefix.'_USERNAME' => $saved['DB_USERNAME'] ?? '',
                $prefix.'_PASSWORD' => $saved['DB_PASSWORD'] ?? '',
            ];
        }

        $prefix = $driver === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';
        $this->envFile->write($path, [
            ...$snapshot,
            'DB_CONNECTION' => $driver,
            'DB_HOST' => $settings['host'],
            'DB_PORT' => $settings['port'],
            'DB_DATABASE' => $settings['database'],
            'DB_USERNAME' => $settings['username'],
            'DB_PASSWORD' => $settings['password'],
            'DB_SSLMODE' => $driver === DatabaseEngine::PGSQL
                ? DatabaseEngine::sslMode($settings['host'])
                : ($saved['DB_SSLMODE'] ?? 'prefer'),
            'DB_SEARCH_PATH' => $saved['DB_SEARCH_PATH'] ?? 'public',
            $prefix.'_HOST' => $settings['host'],
            $prefix.'_PORT' => $settings['port'],
            $prefix.'_DATABASE' => $settings['database'],
            $prefix.'_USERNAME' => $settings['username'],
            $prefix.'_PASSWORD' => $settings['password'],
        ]);
    }
}
