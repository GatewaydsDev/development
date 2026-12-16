<?php

namespace App\Console\Commands;

use App\Services\Database\EnvDatabaseFile;
use App\Services\Database\GatewayDatabase;
use App\Services\Database\TableTransfer;
use App\Support\DatabaseEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use Throwable;

class PrepareDatabase extends Command
{
    protected $signature = 'db:prepare
        {driver : mysql or pgsql}
        {--host= : Database host}
        {--port= : Database port}
        {--database=gateway : Database name}
        {--username= : Database user}
        {--password= : Database password}
        {--copy : Copy saved rows from the database the app is using now}
        {--replace : Replace rows that are already in the target database}
        {--force : Confirm replacing rows that are already saved}
        {--migrate : Apply the schema migrations on the target database}
        {--write : Save this engine in the env file after it is ready}
        {--env-file= : Env file to update when --write is set}';

    protected $description = 'Create the gateway database when it is missing, migrate it, and copy saved rows into it';

    public function handle(GatewayDatabase $databases, TableTransfer $transfer, EnvDatabaseFile $envFile): int
    {
        try {
            $driver = DatabaseEngine::normalize((string) $this->argument('driver'));
            $database = DatabaseEngine::identifier((string) ($this->option('database') ?: 'gateway'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! DatabaseEngine::extensionLoaded($driver)) {
            $this->error('Install the '.DatabaseEngine::extension($driver).' PHP extension before preparing '.$driver.'.');

            return self::FAILURE;
        }

        if ($this->option('replace') && ! $this->option('force')) {
            $this->error('Replacing saved rows needs --force as well as --replace.');

            return self::FAILURE;
        }

        $settings = $this->settings($driver, $envFile);
        $password = $settings['password'];

        try {
            $created = $databases->create($driver, $settings['host'], $settings['port'], $database, $settings['username'], $password);
        } catch (Throwable $exception) {
            $this->error($databases->hide($exception->getMessage(), $password));

            return self::FAILURE;
        }

        $this->info($created
            ? 'Created the '.$database.' database on '.$driver.'.'
            : 'The '.$database.' database already exists on '.$driver.'.');

        $target = $databases->connect($driver, $settings['host'], $settings['port'], $database, $settings['username'], $password);

        if ($this->option('migrate')) {
            try {
                $this->migrate($driver, $settings, $database);
            } catch (Throwable $exception) {
                $this->error($databases->hide($exception->getMessage(), $password));

                return self::FAILURE;
            }

            $this->info('Schema migrations are applied on '.$database.'.');
        }

        if ($this->option('copy')) {
            $copied = $this->copy($databases, $transfer, $target, $driver, $settings, $database, (bool) $this->option('replace'));

            if ($copied === false) {
                return self::FAILURE;
            }
        }

        if ($this->option('write')) {
            $this->call('db:use', [
                'driver' => $driver,
                '--host' => $settings['host'],
                '--port' => $settings['port'],
                '--database' => $database,
                '--username' => $settings['username'],
                '--password' => $password,
                '--env-file' => $this->option('env-file') ?: null,
            ]);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{host: string, port: string, username: string, password: string}  $settings
     */
    private function migrate(string $driver, array $settings, string $database): void
    {
        $connection = config('database.connections.'.$driver);
        config([
            'database.connections.gateway_setup' => array_merge(is_array($connection) ? $connection : [], [
                'driver' => $driver,
                'host' => $settings['host'],
                'port' => $settings['port'],
                'database' => $database,
                'username' => $settings['username'],
                'password' => $settings['password'],
                'search_path' => 'public',
                'sslmode' => env('DB_SSLMODE', 'prefer'),
            ]),
        ]);
        DB::purge('gateway_setup');
        $previous = DB::getDefaultConnection();

        try {
            $code = Artisan::call('migrate', [
                '--database' => 'gateway_setup',
                '--force' => true,
            ]);
            $output = trim(Artisan::output());

            if ($output !== '') {
                $this->line($output);
            }

            if ($code !== 0) {
                throw new \RuntimeException($output !== '' ? $output : 'The schema could not be applied.');
            }
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    /**
     * @param  array{host: string, port: string, username: string, password: string}  $settings
     */
    private function copy(GatewayDatabase $databases, TableTransfer $transfer, PDO $target, string $driver, array $settings, string $database, bool $replace): bool
    {
        $sourceDriver = DB::getDriverName();
        $sourceDatabase = (string) DB::connection()->getDatabaseName();

        if ($sourceDriver === $driver && $sourceDatabase === $database && (string) config('database.connections.'.$driver.'.host') === $settings['host']) {
            $this->error('The source and the target are the same database, so no rows were copied.');

            return false;
        }

        if ($replace) {
            $this->warn('Replacing rows already stored in '.$database.' with rows from '.$sourceDriver.'.');
        }

        $report = $transfer->copy(DB::connection()->getPdo(), $sourceDriver, $target, $driver, $replace);
        $copied = 0;
        $kept = 0;

        foreach ($report as $row) {
            $this->line($row['table'].': '.$row['action'].' ('.$row['rows'].')');

            if ($row['action'] === 'copied') {
                $copied += $row['rows'];
            }

            if ($row['action'] === 'kept') {
                $kept++;
            }
        }

        if ($kept > 0 && ! $replace) {
            $this->warn('Existing rows were left in place. Run the command again with --copy --replace --force to replace them.');
        } else {
            $this->info('Copied '.$copied.' rows into '.$database.'.');
        }

        return true;
    }

    /**
     * @return array{host: string, port: string, username: string, password: string}
     */
    private function settings(string $driver, EnvDatabaseFile $envFile): array
    {
        $saved = $envFile->read($this->option('env-file') ?: base_path('.env'));
        $prefix = $driver === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';
        $option = fn (string $name, string $stored, string $fallback): string => is_string($this->option($name)) && $this->option($name) !== ''
            ? (string) $this->option($name)
            : (($saved[$stored] ?? '') !== '' ? $saved[$stored] : $fallback);

        return [
            'host' => $option('host', $prefix.'_HOST', '127.0.0.1'),
            'port' => $option('port', $prefix.'_PORT', DatabaseEngine::defaultPort($driver)),
            'username' => $option('username', $prefix.'_USERNAME', DatabaseEngine::defaultUsername($driver)),
            'password' => $option('password', $prefix.'_PASSWORD', ''),
        ];
    }
}
