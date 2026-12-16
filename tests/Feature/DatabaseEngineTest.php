<?php

use App\Services\Database\DatabaseConfigWriter;
use App\Services\Database\EnvDatabaseFile;
use App\Services\Database\GatewayDatabase;
use App\Services\Database\TableTransfer;
use App\Support\DatabaseEngine;
use App\Support\PortableView;

test('mysql and pgsql database statements stay driver specific', function () {
    expect(DatabaseEngine::createSql('pgsql', 'gateway'))->toBe('CREATE DATABASE "gateway" ENCODING \'UTF8\' TEMPLATE template0')
        ->and(DatabaseEngine::createSql('mysql', 'gateway'))->toContain('utf8mb4')
        ->and(DatabaseEngine::existsSql('pgsql'))->toContain('pg_database')
        ->and(DatabaseEngine::existsSql('mysql'))->toContain('SCHEMATA')
        ->and(DatabaseEngine::sequenceResetSql('users'))->toContain("pg_get_serial_sequence('users', 'id')")
        ->and(DatabaseEngine::sequenceResetSql('users'))->toContain('setval')
        ->and(DatabaseEngine::castBoolean(0))->toBeFalse()
        ->and(DatabaseEngine::castBoolean(1))->toBeTrue()
        ->and(DatabaseEngine::castBoolean(null))->toBeNull()
        ->and(DatabaseEngine::sslMode('127.0.0.1'))->toBe('prefer')
        ->and(DatabaseEngine::sslMode('localhost'))->toBe('prefer')
        ->and(DatabaseEngine::sslMode('db.example.com'))->toBe('require')
        ->and(fn () => DatabaseEngine::identifier('gateway;drop'))->toThrow(InvalidArgumentException::class)
        ->and(PortableView::sqlFor('pgsql', 'MYSQL VIEW', 'SQLITE VIEW'))->toBeNull()
        ->and(PortableView::sqlFor('mysql', 'MYSQL VIEW', 'SQLITE VIEW'))->toBe('MYSQL VIEW')
        ->and(PortableView::sqlFor('sqlite', 'MYSQL VIEW', 'SQLITE VIEW'))->toBe('SQLITE VIEW');
});

test('postgres connection checks try the named database before defaultdb and postgres', function () {
    expect(DatabaseEngine::probeDatabases('pgsql', 'dbgateway'))->toBe(['dbgateway', 'defaultdb', 'postgres'])
        ->and(DatabaseEngine::probeDatabases('pgsql', 'defaultdb'))->toBe(['defaultdb', 'postgres'])
        ->and(DatabaseEngine::probeDatabases('pgsql', ''))->toBe(['defaultdb', 'postgres'])
        ->and(DatabaseEngine::probeDatabases('mysql', 'gateway'))->toBe(['mysql']);

    $attempts = [];
    $databases = new class($attempts) extends GatewayDatabase
    {
        /**
         * @param  list<string>  $attempts
         */
        public function __construct(private array &$attempts) {}

        public function connect(string $driver, string $host, string $port, string $database, string $username, string $password): PDO
        {
            $this->attempts[] = $database;

            if ($database !== 'postgres') {
                throw new PDOException('SQLSTATE[08006] [7] FATAL: database "'.$database.'" does not exist');
            }

            return new PDO('sqlite::memory:');
        }
    };

    expect($databases->connectServer('pgsql', 'db.example.com', '25060', 'doadmin', 'secret', 'dbgateway'))->toBeInstanceOf(PDO::class)
        ->and($attempts)->toBe(['dbgateway', 'defaultdb', 'postgres']);

    $stopped = [];
    $rejected = new class($stopped) extends GatewayDatabase
    {
        /**
         * @param  list<string>  $stopped
         */
        public function __construct(private array &$stopped) {}

        public function connect(string $driver, string $host, string $port, string $database, string $username, string $password): PDO
        {
            $this->stopped[] = $database;

            throw new PDOException('SQLSTATE[08006] [7] FATAL: password authentication failed for user "doadmin"');
        }
    };

    expect(fn () => $rejected->connectServer('pgsql', 'db.example.com', '25060', 'doadmin', 'secret', 'dbgateway'))
        ->toThrow(PDOException::class, 'password authentication failed')
        ->and($stopped)->toBe(['dbgateway']);
});

test('setting a database keeps both engines and a blank password', function () {
    $path = storage_path('framework/testing-database-save.env');
    file_put_contents($path, "APP_NAME=Gateway\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=gateway\nDB_USERNAME=root\nDB_PASSWORD=mysql-secret\nDB_URL=mysql://root:mysql-secret@127.0.0.1:3306/gateway\n");

    $writer = new DatabaseConfigWriter(new EnvDatabaseFile);
    $writer->save($path, (new EnvDatabaseFile)->read($path), 'pgsql', [
        'host' => 'db.example.com',
        'port' => '25060',
        'database' => 'dbgateway',
        'username' => 'doadmin',
        'password' => 'pg secret',
    ]);

    $saved = (new EnvDatabaseFile)->read($path);

    expect($saved['APP_NAME'])->toBe('Gateway')
        ->and($saved['DB_CONNECTION'])->toBe('pgsql')
        ->and($saved['DB_HOST'])->toBe('db.example.com')
        ->and($saved['DB_PORT'])->toBe('25060')
        ->and($saved['DB_DATABASE'])->toBe('dbgateway')
        ->and($saved['DB_USERNAME'])->toBe('doadmin')
        ->and($saved['DB_PASSWORD'])->toBe('pg secret')
        ->and($saved['DB_SSLMODE'])->toBe('require')
        ->and($saved['DB_URL'])->toBe('')
        ->and($saved['MYSQL_HOST'])->toBe('127.0.0.1')
        ->and($saved['MYSQL_PORT'])->toBe('3306')
        ->and($saved['MYSQL_DATABASE'])->toBe('gateway')
        ->and($saved['MYSQL_USERNAME'])->toBe('root')
        ->and($saved['MYSQL_PASSWORD'])->toBe('mysql-secret')
        ->and($saved['PGSQL_HOST'])->toBe('db.example.com')
        ->and($saved['PGSQL_PASSWORD'])->toBe('pg secret');

    $writer->save($path, $saved, 'pgsql', [
        'host' => 'db.example.com',
        'port' => '25060',
        'database' => 'dbgateway',
        'username' => 'doadmin',
        'password' => '',
    ]);

    $again = (new EnvDatabaseFile)->read($path);

    expect($again['DB_PASSWORD'])->toBe('pg secret')
        ->and($again['PGSQL_PASSWORD'])->toBe('pg secret')
        ->and($again['MYSQL_PASSWORD'])->toBe('mysql-secret');

    @unlink($path);
});

test('the env file can switch engines without dropping the other settings', function () {
    $path = storage_path('framework/testing-database.env');
    file_put_contents($path, "APP_NAME=Gateway\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=gateway\nDB_USERNAME=root\nDB_PASSWORD=local\n");

    $file = new EnvDatabaseFile;
    $file->write($path, [
        'MYSQL_HOST' => '127.0.0.1',
        'MYSQL_PORT' => '3306',
        'MYSQL_DATABASE' => 'gateway',
        'MYSQL_USERNAME' => 'root',
        'MYSQL_PASSWORD' => 'local',
        'DB_CONNECTION' => 'pgsql',
        'DB_PORT' => '5432',
        'DB_USERNAME' => 'postgres',
        'DB_PASSWORD' => 'local',
        'DB_SSLMODE' => 'prefer',
        'DB_SEARCH_PATH' => 'public',
    ]);

    $saved = $file->read($path);

    expect($saved['APP_NAME'])->toBe('Gateway')
        ->and($saved['DB_CONNECTION'])->toBe('pgsql')
        ->and($saved['DB_PORT'])->toBe('5432')
        ->and($saved['DB_DATABASE'])->toBe('gateway')
        ->and($saved['MYSQL_PORT'])->toBe('3306')
        ->and($saved['DB_SEARCH_PATH'])->toBe('public')
        ->and(substr_count(file_get_contents($path), 'DB_CONNECTION='))->toBe(1);

    @unlink($path);
});

test('a replaced copy keeps protected tables that already have rows', function () {
    $source = new PDO('sqlite::memory:');
    $destination = new PDO('sqlite::memory:');

    foreach ([$source, $destination] as $connection) {
        $connection->exec('CREATE TABLE users (id integer primary key, name text)');
        $connection->exec('CREATE TABLE notes (id integer primary key, body text)');
    }

    $source->exec("INSERT INTO users (name) VALUES ('incoming')");
    $source->exec("INSERT INTO notes (body) VALUES ('incoming')");
    $destination->exec("INSERT INTO users (name) VALUES ('kept')");
    $destination->exec("INSERT INTO notes (body) VALUES ('old')");

    $report = (new TableTransfer)->copy($source, 'sqlite', $destination, 'sqlite', true);

    expect(collect($report)->firstWhere('table', 'users')['action'])->toBe('kept')
        ->and($destination->query('SELECT name FROM users')->fetchColumn())->toBe('kept')
        ->and(collect($report)->firstWhere('table', 'notes')['action'])->toBe('copied')
        ->and($destination->query('SELECT body FROM notes')->fetchColumn())->toBe('incoming');
});

test('saved rows copy into an empty database and a second run does not overwrite them', function () {
    $source = new PDO('sqlite::memory:');
    $destination = new PDO('sqlite::memory:');
    $source->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $destination->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    foreach ([$source, $destination] as $connection) {
        $connection->exec('CREATE TABLE notes (id integer primary key, body text, active integer)');
        $connection->exec('CREATE TABLE migrations (id integer primary key, migration text)');
    }

    $source->exec("INSERT INTO notes (body, active) VALUES ('first', 1), ('second', 0)");
    $source->exec("INSERT INTO migrations (migration) VALUES ('create_notes')");
    $destination->exec("INSERT INTO migrations (migration) VALUES ('create_notes')");

    $transfer = new TableTransfer;
    $first = $transfer->copy($source, 'sqlite', $destination, 'sqlite', false);

    expect(collect($first)->firstWhere('table', 'notes'))->toMatchArray(['table' => 'notes', 'action' => 'copied', 'rows' => 2])
        ->and((int) $destination->query('SELECT COUNT(*) FROM notes')->fetchColumn())->toBe(2)
        ->and((int) $destination->query('SELECT COUNT(*) FROM migrations')->fetchColumn())->toBe(1);

    $source->exec("UPDATE notes SET body = 'changed' WHERE id = 1");
    $second = $transfer->copy($source, 'sqlite', $destination, 'sqlite', false);

    expect(collect($second)->firstWhere('table', 'notes')['action'])->toBe('kept')
        ->and($destination->query('SELECT body FROM notes WHERE id = 1')->fetchColumn())->toBe('first');

    $transfer->copy($source, 'sqlite', $destination, 'sqlite', true);

    expect($destination->query('SELECT body FROM notes WHERE id = 1')->fetchColumn())->toBe('changed')
        ->and((int) $destination->query('SELECT COUNT(*) FROM notes')->fetchColumn())->toBe(2);
});

test('an unknown database engine is rejected before any connection is attempted', function () {
    $this->artisan('db:use', ['driver' => 'oracle'])
        ->expectsOutputToContain('Choose mysql or pgsql.')
        ->assertFailed();
});

test('preparing postgres refuses to replace saved rows without force and hides the password', function () {
    $password = 'super-secret-db-password';

    $this->artisan('db:prepare', [
        'driver' => 'pgsql',
        '--replace' => true,
        '--database' => 'gateway',
    ])->expectsOutputToContain('--force')->assertFailed();

    $this->artisan('db:prepare', [
        'driver' => 'pgsql',
        '--host' => '127.0.0.1',
        '--port' => '1',
        '--database' => 'gateway',
        '--username' => 'postgres',
        '--password' => $password,
    ])->doesntExpectOutputToContain($password)->assertFailed();
});
