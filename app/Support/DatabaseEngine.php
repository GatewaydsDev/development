<?php

namespace App\Support;

use InvalidArgumentException;

class DatabaseEngine
{
    public const MYSQL = 'mysql';

    public const PGSQL = 'pgsql';

    /**
     * @return list<string>
     */
    public static function drivers(): array
    {
        return [self::MYSQL, self::PGSQL];
    }

    public static function normalize(string $driver): string
    {
        $driver = strtolower(trim($driver));

        if (! in_array($driver, self::drivers(), true)) {
            throw new InvalidArgumentException('Choose mysql or pgsql.');
        }

        return $driver;
    }

    public static function extension(string $driver): string
    {
        return self::normalize($driver) === self::PGSQL ? 'pdo_pgsql' : 'pdo_mysql';
    }

    public static function extensionLoaded(string $driver): bool
    {
        return extension_loaded(self::extension($driver));
    }

    public static function defaultPort(string $driver): string
    {
        return self::normalize($driver) === self::PGSQL ? '5432' : '3306';
    }

    public static function maintenanceDatabase(string $driver): string
    {
        return self::normalize($driver) === self::PGSQL ? 'postgres' : 'mysql';
    }

    /**
     * Catalogs to try while checking that a server accepts the account.
     * Managed PostgreSQL often has defaultdb and not the postgres database.
     *
     * @return list<string>
     */
    public static function probeDatabases(string $driver, string $target): array
    {
        if (self::normalize($driver) !== self::PGSQL) {
            return [self::maintenanceDatabase($driver)];
        }

        $names = [];

        foreach ([$target, 'defaultdb', 'postgres'] as $name) {
            $name = trim($name);

            if ($name === '' || in_array($name, $names, true)) {
                continue;
            }

            $names[] = $name;
        }

        return $names;
    }

    public static function defaultUsername(string $driver): string
    {
        return self::normalize($driver) === self::PGSQL ? 'postgres' : 'root';
    }

    public static function sslMode(string $host): string
    {
        $host = strtolower(trim($host));

        return in_array($host, ['127.0.0.1', 'localhost', '::1'], true) ? 'prefer' : 'require';
    }

    public static function identifier(string $name): string
    {
        $name = trim($name);

        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException('The database name can only use letters, numbers, and underscores.');
        }

        return $name;
    }

    public static function quote(string $driver, string $identifier): string
    {
        $identifier = self::identifier($identifier);

        return self::normalize($driver) === self::MYSQL
            ? '`'.$identifier.'`'
            : '"'.$identifier.'"';
    }

    public static function existsSql(string $driver): string
    {
        return self::normalize($driver) === self::PGSQL
            ? 'SELECT 1 FROM pg_database WHERE datname = ?'
            : 'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?';
    }

    public static function createSql(string $driver, string $database): string
    {
        $quoted = self::quote($driver, $database);

        if (self::normalize($driver) === self::PGSQL) {
            return 'CREATE DATABASE '.$quoted." ENCODING 'UTF8' TEMPLATE template0";
        }

        return 'CREATE DATABASE '.$quoted.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    public static function sequenceResetSql(string $table, string $column = 'id'): string
    {
        $table = self::identifier($table);
        $column = self::identifier($column);

        return "SELECT setval(pg_get_serial_sequence('{$table}', '{$column}'), COALESCE((SELECT MAX({$column}) FROM \"{$table}\"), 1), (SELECT MAX({$column}) FROM \"{$table}\") IS NOT NULL)";
    }

    public static function castBoolean(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? ((string) $value === '1');
    }
}
