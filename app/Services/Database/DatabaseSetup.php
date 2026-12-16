<?php

namespace App\Services\Database;

use App\Models\User;
use App\Models\UserActivity;
use App\Services\UserActivityLogger;
use App\Support\DatabaseEngine;
use App\Support\ProtectedTables;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseSetup
{
    public function __construct(
        private GatewayDatabase $databases,
        private TableTransfer $transfer,
        private EnvDatabaseFile $envFile,
        private DatabaseConfigWriter $writer,
        private PostgresSchemaObjects $schemaObjects,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function screen(): array
    {
        $driver = (string) config('database.default');
        $connection = config('database.connections.'.$driver);
        $connection = is_array($connection) ? $connection : [];
        $saved = $this->envFile->read(base_path('.env'));

        return [
            'current' => [
                'driver' => $driver,
                'host' => (string) ($connection['host'] ?? '127.0.0.1'),
                'port' => (string) ($connection['port'] ?? ''),
                'database' => (string) ($connection['database'] ?? ''),
                'username' => (string) ($connection['username'] ?? ''),
            ],
            'extensions' => [
                'mysql' => DatabaseEngine::extensionLoaded(DatabaseEngine::MYSQL),
                'pgsql' => DatabaseEngine::extensionLoaded(DatabaseEngine::PGSQL),
            ],
            'passwords' => [
                'mysql' => $this->rememberedPassword(DatabaseEngine::MYSQL, $saved) !== '',
                'pgsql' => $this->rememberedPassword(DatabaseEngine::PGSQL, $saved) !== '',
            ],
            'connections' => [
                'mysql' => $this->visibleDraft(DatabaseEngine::MYSQL, $saved, $driver, $connection),
                'pgsql' => $this->visibleDraft(DatabaseEngine::PGSQL, $saved, $driver, $connection),
            ],
            'selected' => $this->draftDriver($driver),
        ];
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    public function test(array $settings): string
    {
        if (! DatabaseEngine::extensionLoaded($settings['driver'])) {
            throw new InvalidArgumentException('Install the '.DatabaseEngine::extension($settings['driver']).' PHP extension before using '.$settings['driver'].'.');
        }

        $server = $this->databases->connectServer(
            $settings['driver'],
            $settings['host'],
            $settings['port'],
            $settings['username'],
            $settings['password'],
            $settings['database'],
        );
        $server->query('SELECT 1');

        if (! $this->databases->exists($server, $settings['driver'], $settings['database'])) {
            return 'Connection successful. The '.$settings['database'].' database is not created yet. Create it and apply migrations.';
        }

        $this->open($settings)->query('SELECT 1');

        return 'Connection successful. The '.$settings['database'].' database already exists. Apply migrations, then use this database.';
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @return list<string>
     */
    /**
     * @param  (callable(string, string, string): void)|null  $progress
     */
    public function prepare(array $settings, bool $copy, bool $replace, ?callable $progress = null, bool $clean = false, bool $overwriteProtected = false): array
    {
        set_time_limit(0);
        $this->report($progress, 'connect', 'running', 'Checking the '.$settings['driver'].' server');
        $this->report($progress, 'create', 'running', 'Creating the '.$settings['database'].' database');
        $created = $this->databases->create(
            $settings['driver'],
            $settings['host'],
            $settings['port'],
            $settings['database'],
            $settings['username'],
            $settings['password'],
        );
        $lines = [$created
            ? 'Created the '.$settings['database'].' database.'
            : 'The '.$settings['database'].' database already exists.'];
        $this->report($progress, 'connect', 'done', 'Connected to the '.$settings['driver'].' server.');
        $this->report($progress, 'create', 'done', $lines[0]);
        $this->announceWork($settings, $copy, $progress);

        $this->migrate($settings, $progress);
        $lines[] = 'Schema migrations are applied.';

        if ($settings['driver'] === DatabaseEngine::PGSQL) {
            $source = $this->mysqlSource();

            if ($source instanceof PDO) {
                $lines = [...$lines, ...$this->schemaObjects->sync($source, $this->open($settings), $progress)];
            }
        }

        if ($clean) {
            $lines = [...$lines, ...$this->cleanStart($settings, $progress)];
        } elseif ($copy) {
            $lines = [...$lines, ...$this->copy($settings, $replace, $progress, $overwriteProtected)];
        }

        return $lines;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    public function use(array $settings, ?User $user, bool $copy = false, bool $replace = false, ?callable $progress = null, bool $overwriteProtected = false): array
    {
        set_time_limit(0);
        $lines = [];

        if (! $this->sameDatabase($settings)) {
            $lines = $this->prepare($settings, $copy, $replace, $progress, false, $overwriteProtected);

            if ($copy && ! $replace && str_contains(implode(' ', $lines), 'left in place')) {
                throw new RuntimeException('Type REPLACE to copy your account into this database, then click Use this database.');
            }
        } elseif ($settings['driver'] === DatabaseEngine::PGSQL) {
            $this->announceWork($settings, false, $progress);
            $this->migrate($settings, $progress);
            $source = $this->mysqlSource();

            if ($source instanceof PDO) {
                $lines = $this->schemaObjects->sync($source, $this->open($settings), $progress);
            }
        }

        $connection = $this->open($settings);

        if (! $this->hasDatabaseManager($connection, $settings['driver'], $user)) {
            $lines = [...$lines, ...$this->importSavedMysql($settings, $progress)];
            $connection = $this->open($settings);
        }

        $this->report($progress, 'switch', 'running', 'Switching the application to this database');

        if (! $this->hasDatabaseManager($connection, $settings['driver'], $user)) {
            throw new RuntimeException('Your account is not in that database yet. Copy the saved rows first, then switch.');
        }

        $path = base_path('.env');
        $this->writer->save($path, $this->envFile->read($path), $settings['driver'], $settings);

        if (is_file(base_path('bootstrap/cache/config.php'))) {
            Artisan::call('config:clear');
        }

        $this->report($progress, 'switch', 'done', 'This database is now the one the application uses.');

        return $lines;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $input
     * @return array{driver: string, host: string, port: string, database: string, username: string, password: string}
     */
    public function settings(array $input): array
    {
        $driver = DatabaseEngine::normalize($input['driver']);
        $saved = $this->envFile->read(base_path('.env'));
        $password = trim($input['password']);

        if ($password === '') {
            $password = $this->draftPassword($driver) ?: $this->rememberedPassword($driver, $saved);
        }

        return [
            'driver' => $driver,
            'host' => $this->databases->host($input['host']),
            'port' => $this->databases->port($input['port'] !== '' ? $input['port'] : DatabaseEngine::defaultPort($driver)),
            'database' => DatabaseEngine::identifier($input['database'] !== '' ? $input['database'] : 'gateway'),
            'username' => trim($input['username']) !== '' ? trim($input['username']) : DatabaseEngine::defaultUsername($driver),
            'password' => $password,
        ];
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $input
     */
    public function keep(array $input): void
    {
        $driver = DatabaseEngine::normalize($input['driver']);
        $existing = session('database_form');
        $existing = is_array($existing) ? $existing : [];
        $password = $input['password'];

        if ($password === '' && ($existing['driver'] ?? '') === $driver) {
            $password = (string) ($existing['password'] ?? '');
        }

        session(['database_form' => [
            'driver' => $driver,
            'host' => $input['host'],
            'port' => $input['port'],
            'database' => $input['database'],
            'username' => $input['username'],
            'password' => $password,
        ]]);
    }

    /**
     * @param  array<string, string>  $saved
     * @param  array<string, mixed>  $connection
     * @return array{host: string, port: string, database: string, username: string}
     */
    private function visibleDraft(string $driver, array $saved, string $active, array $connection): array
    {
        $draft = session('database_form');

        if (is_array($draft) && ($draft['driver'] ?? '') === $driver) {
            return [
                'host' => (string) ($draft['host'] ?? ''),
                'port' => (string) ($draft['port'] ?? ''),
                'database' => (string) ($draft['database'] ?? ''),
                'username' => (string) ($draft['username'] ?? ''),
            ];
        }

        return $this->writer->visibleConnection($saved, $driver, $active === $driver, $connection);
    }

    private function draftDriver(string $fallback): string
    {
        $draft = session('database_form');
        $driver = is_array($draft) ? (string) ($draft['driver'] ?? '') : '';

        return in_array($driver, DatabaseEngine::drivers(), true) ? $driver : $fallback;
    }

    private function draftPassword(string $driver): string
    {
        $draft = session('database_form');

        if (! is_array($draft) || ($draft['driver'] ?? '') !== $driver) {
            return '';
        }

        return (string) ($draft['password'] ?? '');
    }

    /**
     * @param  array<string, string>  $saved
     */
    private function rememberedPassword(string $driver, array $saved): string
    {
        $prefix = $driver === DatabaseEngine::PGSQL ? 'PGSQL' : 'MYSQL';

        if (($saved[$prefix.'_PASSWORD'] ?? '') !== '') {
            return $saved[$prefix.'_PASSWORD'];
        }

        if (strtolower($saved['DB_CONNECTION'] ?? '') === $driver) {
            return $saved['DB_PASSWORD'] ?? '';
        }

        return '';
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    private function open(array $settings): PDO
    {
        if (! DatabaseEngine::extensionLoaded($settings['driver'])) {
            throw new InvalidArgumentException('Install the '.DatabaseEngine::extension($settings['driver']).' PHP extension before using '.$settings['driver'].'.');
        }

        return $this->databases->connect(
            $settings['driver'],
            $settings['host'],
            $settings['port'],
            $settings['database'],
            $settings['username'],
            $settings['password'],
        );
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @param  (callable(string, string, string): void)|null  $progress
     */
    private function migrate(array $settings, ?callable $progress = null): void
    {
        $connection = config('database.connections.'.$settings['driver']);
        config([
            'database.connections.gateway_setup' => array_merge(is_array($connection) ? $connection : [], [
                'driver' => $settings['driver'],
                'host' => $settings['host'],
                'port' => $settings['port'],
                'database' => $settings['database'],
                'username' => $settings['username'],
                'password' => $settings['password'],
                'search_path' => 'public',
                'sslmode' => env('DB_SSLMODE', 'prefer'),
            ]),
        ]);
        DB::purge('gateway_setup');
        $previous = DB::getDefaultConnection();
        $this->report($progress, 'schema', 'running', 'Applying schema migrations');

        try {
            $console = $progress === null ? null : new MigrationProgressOutput($progress);
            $code = Artisan::call('migrate', [
                '--database' => 'gateway_setup',
                '--force' => true,
            ], $console);
            $artisanOutput = trim(Artisan::output());

            if ($code !== 0) {
                throw new RuntimeException($artisanOutput !== '' ? $artisanOutput : 'The schema could not be applied.');
            }

            $this->report($progress, 'schema', 'done', 'Schema migrations are applied.');
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    private function copy(array $settings, bool $replace, ?callable $progress = null, bool $overwriteProtected = false): array
    {
        if ($this->sameDatabase($settings)) {
            throw new RuntimeException('The source and the target are the same database, so no rows were copied.');
        }

        $this->report($progress, 'copy', 'running', 'Copying saved rows');
        $target = $this->open($settings);
        $report = $this->transfer->copy(
            DB::connection()->getPdo(),
            DB::getDriverName(),
            $target,
            $settings['driver'],
            $replace,
            function (string $table, string $status, int $rows) use ($progress): void {
                $this->report(
                    $progress,
                    'copy:'.$table,
                    $status === 'running' ? 'running' : 'done',
                    $status === 'running' ? 'Copying '.$table : 'Copied '.$table.' ('.$rows.' rows)',
                );
            },
            null,
            $overwriteProtected,
        );
        $lines = [];
        $kept = 0;
        $copied = 0;

        foreach ($report as $row) {
            $lines[] = $row['table'].': '.$row['action'].' ('.$row['rows'].')';
            $copied += $row['action'] === 'copied' ? $row['rows'] : 0;
            $kept += $row['action'] === 'kept' ? 1 : 0;
        }

        $summary = $kept > 0 && ! $replace
            ? 'Existing rows were left in place. Type REPLACE to copy over them.'
            : 'Copied '.$copied.' rows.';
        $lines[] = $summary;
        $this->report($progress, 'copy', str_contains($summary, 'left in place') ? 'error' : 'done', $summary);

        return $lines;
    }

    /**
     * @param  (callable(string, string, string): void)|null  $progress
     */
    private function mysqlSource(): ?PDO
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return DB::connection()->getPdo();
        }

        $saved = $this->envFile->read(base_path('.env'));

        if (($saved['MYSQL_HOST'] ?? '') === '' || ($saved['MYSQL_DATABASE'] ?? '') === '') {
            return null;
        }

        return $this->databases->connect(
            DatabaseEngine::MYSQL,
            $saved['MYSQL_HOST'],
            $saved['MYSQL_PORT'] ?? '3306',
            $saved['MYSQL_DATABASE'],
            $saved['MYSQL_USERNAME'] ?? 'root',
            $saved['MYSQL_PASSWORD'] ?? '',
        );
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    private function announceWork(array $settings, bool $copy, ?callable $progress): void
    {
        $total = $this->workTotal($settings, $copy);
        $this->report($progress, 'plan', 'running', $total.' items to migrate', $total);
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    private function workTotal(array $settings, bool $copy): int
    {
        $total = $this->pendingMigrations($this->open($settings));
        $source = $settings['driver'] === DatabaseEngine::PGSQL ? $this->mysqlSource() : null;

        if ($source instanceof PDO) {
            $views = (int) $source->query('SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE()')->fetchColumn();
            $total += $views + 3;
        }

        if ($copy && ! $this->sameDatabase($settings)) {
            $counter = $source instanceof PDO ? $source : DB::connection()->getPdo();
            $total += (int) $counter->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND table_name <> 'migrations'")->fetchColumn();
        }

        return $total;
    }

    private function pendingMigrations(PDO $target): int
    {
        $files = glob(database_path('migrations/*.php')) ?: [];
        $names = array_map(
            fn (string $path): string => pathinfo($path, PATHINFO_FILENAME),
            $files,
        );

        try {
            $ran = $target->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) {
            $ran = [];
        }

        return count(array_diff($names, is_array($ran) ? $ran : []));
    }

    private function report(?callable $progress, string $id, string $status, string $message, ?int $total = null): void
    {
        if ($progress !== null) {
            $progress($id, $status, $message, $total);
        }
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    private function sameDatabase(array $settings): bool
    {
        $current = (string) config('database.default');

        return $current === $settings['driver']
            && (string) config('database.connections.'.$current.'.host') === $settings['host']
            && (string) config('database.connections.'.$current.'.port') === $settings['port']
            && (string) config('database.connections.'.$current.'.database') === $settings['database'];
    }

    /**
     * @return list<string>
     */
    public static function preservedTables(): array
    {
        return ProtectedTables::names();
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @return list<string>
     */
    public function preview(array $settings, bool $copy, bool $replace, bool $clean, bool $overwriteProtected): array
    {
        $lines = ['Dry run. No tables were changed.'];
        $lines[] = 'Protected: '.implode(', ', ProtectedTables::names()).'.';

        try {
            $present = $this->transfer->tables($this->open($settings), $settings['driver']);
        } catch (Throwable $exception) {
            $lines[] = 'The target database could not be opened yet. '.$exception->getMessage();

            return $lines;
        }

        $kept = array_values(array_intersect(ProtectedTables::names(), $present));
        $lines[] = 'Already on this server: '.($kept === [] ? 'none of the protected tables' : implode(', ', $kept)).'.';

        if ($clean) {
            $clear = array_values(array_diff($present, ProtectedTables::names()));
            $lines[] = 'Clean start would empty '.count($clear).' tables and leave the protected tables in place.';
        }

        if ($copy) {
            $lines[] = $overwriteProtected && $replace
                ? 'Copy would overwrite protected tables that already have rows.'
                : 'Copy would fill empty protected tables and leave protected tables that already have rows.';
        }

        $lines[] = 'Schema changes would run on '.$settings['database'].'.';

        return $lines;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    public function audit(User $user, array $settings, string $action, bool $clean, bool $copy, bool $replace, bool $overwriteProtected): void
    {
        app(UserActivityLogger::class)->log(
            $user,
            UserActivity::TYPE_RECORD_UPDATED,
            $action,
            $action.' for '.$settings['database'].' on '.$settings['host'].'.',
            metadata: [
                'driver' => $settings['driver'],
                'host' => $settings['host'],
                'port' => $settings['port'],
                'database' => $settings['database'],
                'clean' => $clean,
                'copy' => $copy,
                'replace' => $replace,
                'overwrite_protected' => $overwriteProtected,
                'backup_confirmed' => true,
            ],
            pageName: 'Database',
        );
    }

    private function quoteUsers(string $driver): string
    {
        return $driver === DatabaseEngine::MYSQL ? '`users`' : '"users"';
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    private function cleanStart(array $settings, ?callable $progress): array
    {
        $this->report($progress, 'clean', 'running', 'Keeping protected records');
        $connection = $this->open($settings);
        $driver = $settings['driver'];

        if (! $this->hasDatabaseManager($connection, $driver, null) && ! $this->savedMysqlMatches($settings)) {
            $source = $this->mysqlSource();

            if ($source instanceof PDO) {
                $this->transfer->copy(
                    $source,
                    DatabaseEngine::MYSQL,
                    $connection,
                    $driver,
                    true,
                    null,
                    ['languages', 'user_levels', 'users'],
                );
            }
        }

        $cleared = $this->clearBusinessTables($connection, $driver);
        $message = 'Cleared '.$cleared.' tables. Accounts, access, company settings, activity, and government opportunities were kept.';
        $this->report($progress, 'clean', 'done', $message);

        return [$message];
    }

    private function clearBusinessTables(PDO $connection, string $driver): int
    {
        $keep = self::preservedTables();
        $tables = array_values(array_filter(
            $this->transfer->tables($connection, $driver),
            fn (string $table): bool => ! in_array($table, $keep, true) && ! ProtectedTables::contains($table),
        ));

        if ($tables === []) {
            return 0;
        }

        $references = $this->keptForeignKeys($connection, $driver);

        foreach ($references as $reference) {
            if (! $reference['nullable'] || ! in_array($reference['referenced'], $tables, true)) {
                continue;
            }

            $connection->exec(
                'UPDATE '.DatabaseEngine::quote($driver, $reference['table'])
                .' SET '.DatabaseEngine::quote($driver, $reference['column']).' = NULL'
            );
        }

        $referenced = array_values(array_unique(array_map(
            fn (array $reference): string => $reference['referenced'],
            $references,
        )));
        $truncate = array_values(array_filter(
            $tables,
            fn (string $table): bool => ! in_array($table, $referenced, true),
        ));
        $delete = array_values(array_filter(
            $tables,
            fn (string $table): bool => in_array($table, $referenced, true),
        ));

        if ($driver === DatabaseEngine::PGSQL) {
            $connection->beginTransaction();

            try {
                if ($truncate !== []) {
                    $list = implode(', ', array_map(
                        fn (string $table): string => DatabaseEngine::quote($driver, $table),
                        $truncate,
                    ));
                    $connection->exec('TRUNCATE TABLE '.$list.' RESTART IDENTITY');
                }

                foreach ($delete as $table) {
                    $connection->exec('DELETE FROM '.DatabaseEngine::quote($driver, $table));
                }

                $connection->commit();
            } catch (Throwable $exception) {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }

                throw $exception;
            }

            return count($tables);
        }

        $connection->exec('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($tables as $table) {
                $connection->exec('TRUNCATE TABLE '.DatabaseEngine::quote($driver, $table));
            }
        } finally {
            $connection->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        return count($tables);
    }

    /**
     * @return list<array{table: string, column: string, referenced: string, nullable: bool}>
     */
    private function keptForeignKeys(PDO $connection, string $driver): array
    {
        $protected = implode(', ', array_map(
            fn (string $table): string => "'".DatabaseEngine::identifier($table)."'",
            self::preservedTables(),
        ));

        if ($driver === DatabaseEngine::PGSQL) {
            $sql = <<<SQL
                SELECT tc.table_name, kcu.column_name, ccu.table_name AS referenced, cols.is_nullable
                FROM information_schema.table_constraints tc
                JOIN information_schema.key_column_usage kcu
                    ON tc.constraint_name = kcu.constraint_name AND tc.table_schema = kcu.table_schema
                JOIN information_schema.constraint_column_usage ccu
                    ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
                JOIN information_schema.columns cols
                    ON cols.table_schema = tc.table_schema AND cols.table_name = tc.table_name AND cols.column_name = kcu.column_name
                WHERE tc.constraint_type = 'FOREIGN KEY'
                    AND tc.table_schema = 'public'
                    AND tc.table_name IN ({$protected})
            SQL;
        } else {
            $sql = <<<SQL
                SELECT kcu.TABLE_NAME AS table_name, kcu.COLUMN_NAME AS column_name,
                    kcu.REFERENCED_TABLE_NAME AS referenced, c.IS_NULLABLE AS is_nullable
                FROM information_schema.KEY_COLUMN_USAGE kcu
                JOIN information_schema.COLUMNS c
                    ON c.TABLE_SCHEMA = kcu.TABLE_SCHEMA AND c.TABLE_NAME = kcu.TABLE_NAME AND c.COLUMN_NAME = kcu.COLUMN_NAME
                WHERE kcu.TABLE_SCHEMA = DATABASE()
                    AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
                    AND kcu.TABLE_NAME IN ({$protected})
            SQL;
        }

        $rows = $connection->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $keys = [];

        foreach ($rows as $row) {
            $record = array_change_key_case($row);
            $keys[] = [
                'table' => (string) $record['table_name'],
                'column' => (string) $record['column_name'],
                'referenced' => (string) $record['referenced'],
                'nullable' => strtoupper((string) $record['is_nullable']) === 'YES',
            ];
        }

        return $keys;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    private function importSavedMysql(array $settings, ?callable $progress): array
    {
        if ($this->savedMysqlMatches($settings)) {
            return [];
        }

        $source = $this->mysqlSource();

        if (! $source instanceof PDO) {
            return [];
        }

        $this->report($progress, 'copy', 'running', 'Copying saved rows from MySQL');
        $report = $this->transfer->copy(
            $source,
            DatabaseEngine::MYSQL,
            $this->open($settings),
            $settings['driver'],
            true,
            function (string $table, string $status, int $rows) use ($progress): void {
                $this->report(
                    $progress,
                    'copy:'.$table,
                    $status === 'running' ? 'running' : 'done',
                    $status === 'running' ? 'Copying '.$table : 'Copied '.$table.' ('.$rows.' rows)',
                );
            },
        );
        $copied = 0;
        $lines = [];

        foreach ($report as $row) {
            $lines[] = $row['table'].': '.$row['action'].' ('.$row['rows'].')';
            $copied += $row['action'] === 'copied' ? $row['rows'] : 0;
        }

        $summary = 'Copied '.$copied.' saved rows from MySQL.';
        $lines[] = $summary;
        $this->report($progress, 'copy', 'done', $summary);

        return $lines;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $settings
     */
    private function savedMysqlMatches(array $settings): bool
    {
        if ($settings['driver'] !== DatabaseEngine::MYSQL) {
            return false;
        }

        $saved = $this->envFile->read(base_path('.env'));

        return ($saved['MYSQL_HOST'] ?? '') === $settings['host']
            && (string) ($saved['MYSQL_PORT'] ?? '3306') === (string) $settings['port']
            && ($saved['MYSQL_DATABASE'] ?? '') === $settings['database'];
    }

    private function hasDatabaseManager(PDO $connection, string $driver, ?User $user): bool
    {
        $users = $this->quoteUsers($driver);
        $email = strtolower($user?->email ?? User::PRIVATE_ACCOUNT_EMAIL);
        $master = $driver === DatabaseEngine::PGSQL ? 'is_master IS TRUE' : 'is_master = 1';
        $statement = $connection->prepare("SELECT 1 FROM {$users} WHERE LOWER(email) = ? OR {$master} LIMIT 1");

        try {
            $statement->execute([$email]);
        } catch (Throwable) {
            throw new RuntimeException('Apply the schema and copy the saved rows before switching. This database does not have the account table yet.');
        }

        return $statement->fetchColumn() !== false;
    }
}
