<?php

namespace App\Console\Commands;

use App\Services\Database\DatabaseConfigWriter;
use App\Services\Database\EnvDatabaseFile;
use App\Services\Database\GatewayDatabase;
use App\Support\DatabaseEngine;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

class UseDatabase extends Command
{
    protected $signature = 'db:use
        {driver : mysql or pgsql}
        {--host= : Database host}
        {--port= : Database port}
        {--database=gateway : Database name}
        {--username= : Database user}
        {--password= : Database password}
        {--check : Test the connection without writing .env}
        {--env-file= : Env file to update}';

    protected $description = 'Check a MySQL or PostgreSQL connection and save it as the database the app uses';

    public function handle(GatewayDatabase $databases, EnvDatabaseFile $envFile, DatabaseConfigWriter $writer): int
    {
        try {
            $driver = DatabaseEngine::normalize((string) $this->argument('driver'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! DatabaseEngine::extensionLoaded($driver)) {
            $this->error('Install the '.DatabaseEngine::extension($driver).' PHP extension before using '.$driver.'.');

            return self::FAILURE;
        }

        $path = $this->envPath();
        $saved = $envFile->read($path);
        $settings = $this->settings($driver, $saved);
        $password = $settings['password'];

        try {
            $connection = $databases->connect(
                $driver,
                $settings['host'],
                $settings['port'],
                $settings['database'],
                $settings['username'],
                $password,
            );
            $connection->query('SELECT 1');
        } catch (Throwable $exception) {
            $this->error($databases->hide($exception->getMessage(), $password));
            $this->line('If the database has not been created yet, run php artisan db:prepare '.$driver.'.');

            return self::FAILURE;
        }

        $this->info($driver.' accepted a connection to '.$settings['database'].' on '.$settings['host'].':'.$settings['port'].'.');

        if ($this->option('check')) {
            $this->line('The env file was left unchanged.');

            return self::SUCCESS;
        }

        $writer->save($path, $saved, $driver, $settings);
        $this->info('Saved '.$driver.' in the env file. Reload PHP so the running app reads it.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $saved
     * @return array{host: string, port: string, database: string, username: string, password: string}
     */
    private function settings(string $driver, array $saved): array
    {
        $prefix = $driver === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';

        return [
            'host' => $this->value('host', $saved, $prefix.'_HOST', '127.0.0.1'),
            'port' => $this->value('port', $saved, $prefix.'_PORT', DatabaseEngine::defaultPort($driver)),
            'database' => DatabaseEngine::identifier((string) ($this->option('database') ?: 'gateway')),
            'username' => $this->value('username', $saved, $prefix.'_USERNAME', DatabaseEngine::defaultUsername($driver)),
            'password' => $this->value('password', $saved, $prefix.'_PASSWORD', ''),
        ];
    }

    /**
     * @param  array<string, string>  $saved
     */
    private function value(string $option, array $saved, string $storedKey, string $fallback): string
    {
        $given = $this->option($option);

        if (is_string($given) && $given !== '') {
            return $given;
        }

        if (($saved[$storedKey] ?? '') !== '') {
            return $saved[$storedKey];
        }

        if (($saved['DB_CONNECTION'] ?? '') === strtolower(substr($storedKey, 0, strpos($storedKey, '_') ?: 0))) {
            $shared = [
                'HOST' => 'DB_HOST',
                'PORT' => 'DB_PORT',
                'USERNAME' => 'DB_USERNAME',
                'PASSWORD' => 'DB_PASSWORD',
            ];
            $suffix = substr($storedKey, strpos($storedKey, '_') + 1);

            if (isset($shared[$suffix]) && ($saved[$shared[$suffix]] ?? '') !== '') {
                return $saved[$shared[$suffix]];
            }
        }

        return $fallback;
    }

    private function envPath(): string
    {
        $path = $this->option('env-file');

        return is_string($path) && $path !== '' ? $path : base_path('.env');
    }
}
