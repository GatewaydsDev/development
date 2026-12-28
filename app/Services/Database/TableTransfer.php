<?php

namespace App\Services\Database;

use App\Support\DatabaseEngine;
use App\Support\ProtectedTables;
use PDO;
use RuntimeException;
use Throwable;

class TableTransfer
{
    /**
     * @return list<array{table: string, action: string, rows: int}>
     */
    /**
     * @param  (callable(string, string, int): void)|null  $progress
     */
    public function copy(PDO $source, string $sourceDriver, PDO $destination, string $destinationDriver, bool $replace, ?callable $progress = null, ?array $only = null, bool $overwriteProtected = false): array
    {
        $sourceDriver = $this->engine($sourceDriver);
        $destinationDriver = $this->engine($destinationDriver);
        $tables = array_values(array_intersect(
            $this->tables($source, $sourceDriver),
            $this->tables($destination, $destinationDriver),
        ));

        if ($only !== null) {
            $wanted = array_values(array_unique($only));
            $tables = array_values(array_filter(
                $wanted,
                fn (string $table): bool => in_array($table, $tables, true),
            ));
        }
        $report = [];
        $blocked = [];

        foreach ($tables as $table) {
            if ($table === 'migrations') {
                continue;
            }

            if ($this->count($destination, $destinationDriver, $table) > 0) {
                $blocked[] = $table;
            }
        }

        if ($blocked !== [] && ! $replace) {
            foreach ($tables as $table) {
                if ($table === 'migrations') {
                    continue;
                }

                $rows = $this->count($destination, $destinationDriver, $table);
                $report[] = [
                    'table' => $table,
                    'action' => $rows > 0 ? 'kept' : 'empty',
                    'rows' => $rows,
                ];
            }

            return $report;
        }

        $this->constraints($destination, $destinationDriver, false);

        try {
            foreach ($tables as $table) {
                if ($table === 'migrations') {
                    $report[] = ['table' => $table, 'action' => 'kept', 'rows' => $this->count($destination, $destinationDriver, $table)];

                    continue;
                }

                $progress && $progress($table, 'running', 0);

                $protected = ProtectedTables::contains($table);
                $existing = $this->count($destination, $destinationDriver, $table);

                if ($protected && $existing > 0 && ! $overwriteProtected) {
                    $report[] = ['table' => $table, 'action' => 'kept', 'rows' => $existing];
                    $progress && $progress($table, 'done', $existing);

                    continue;
                }

                $destination->beginTransaction();

                try {
                    if ($replace && ! ($protected && ! $overwriteProtected)) {
                        $this->deleteAll($destination, $destinationDriver, $table);
                    }

                    $rows = $this->insertFrom($source, $sourceDriver, $destination, $destinationDriver, $table);
                    $destination->commit();
                } catch (Throwable $exception) {
                    if ($destination->inTransaction()) {
                        $destination->rollBack();
                    }

                    throw $exception;
                }

                $report[] = ['table' => $table, 'action' => 'copied', 'rows' => $rows];
                $progress && $progress($table, 'done', $rows);
            }
        } finally {
            $this->constraints($destination, $destinationDriver, true);
        }

        if ($destinationDriver === DatabaseEngine::PGSQL) {
            $this->resetSequences($destination, $tables);
        }

        return $report;
    }

    /**
     * @param  list<string>  $tables
     */
    public function resetSequences(PDO $destination, array $tables): void
    {
        $column = $destination->prepare(
            "SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = 'id'"
        );
        $sequence = $destination->prepare('SELECT pg_get_serial_sequence(?, \'id\') AS sequence');

        foreach ($tables as $table) {
            if ($table === 'migrations') {
                continue;
            }

            $column->execute([$table]);

            if ($column->fetchColumn() === false) {
                continue;
            }

            $sequence->execute([$table]);
            $name = $sequence->fetchColumn();

            if (! is_string($name) || $name === '') {
                continue;
            }

            $destination->exec(DatabaseEngine::sequenceResetSql($table));
        }
    }

    /**
     * @return list<string>
     */
    public function tables(PDO $connection, string $driver): array
    {
        $driver = $this->engine($driver);

        if ($driver === 'sqlite') {
            $rows = $connection->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");

            return array_map(fn (array $row): string => $this->field($row, 'name'), $rows->fetchAll(PDO::FETCH_ASSOC));
        }

        if ($driver === DatabaseEngine::PGSQL) {
            $rows = $connection->query("SELECT tablename AS name FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");

            return array_map(fn (array $row): string => $this->field($row, 'name'), $rows->fetchAll(PDO::FETCH_ASSOC));
        }

        $rows = $connection->query("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name");

        return array_map(fn (array $row): string => $this->field($row, 'name'), $rows->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return list<string>
     */
    public function booleanColumns(PDO $connection, string $driver, string $table): array
    {
        $table = DatabaseEngine::identifier($table);

        if ($this->engine($driver) !== DatabaseEngine::PGSQL) {
            return [];
        }

        $statement = $connection->prepare(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND data_type = 'boolean' ORDER BY ordinal_position"
        );
        $statement->execute([$table]);

        return array_map(fn (array $row): string => $this->field($row, 'column_name'), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return list<string>
     */
    public function binaryColumns(PDO $connection, string $driver, string $table): array
    {
        $table = DatabaseEngine::identifier($table);

        if ($this->engine($driver) !== DatabaseEngine::PGSQL) {
            return [];
        }

        $statement = $connection->prepare(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND udt_name = 'bytea' ORDER BY ordinal_position"
        );
        $statement->execute([$table]);

        return array_map(fn (array $row): string => $this->field($row, 'column_name'), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function count(PDO $connection, string $driver, string $table): int
    {
        $quoted = $this->quote($driver, $table);
        $count = $connection->query('SELECT COUNT(*) FROM '.$quoted)->fetchColumn();

        return (int) $count;
    }

    private function deleteAll(PDO $connection, string $driver, string $table): void
    {
        $connection->exec('DELETE FROM '.$this->quote($driver, $table));
    }

    private function insertFrom(PDO $source, string $sourceDriver, PDO $destination, string $destinationDriver, string $table): int
    {
        $columns = array_values(array_intersect(
            $this->columns($source, $sourceDriver, $table),
            $this->columns($destination, $destinationDriver, $table),
        ));

        if ($columns === []) {
            return 0;
        }

        $booleans = array_flip($this->booleanColumns($destination, $destinationDriver, $table));
        $binaries = array_flip($this->binaryColumns($destination, $destinationDriver, $table));
        $quotedTable = $this->quote($destinationDriver, $table);
        $quotedColumns = implode(', ', array_map(fn (string $column): string => $this->quote($destinationDriver, $column), $columns));
        $placeholders = implode(', ', array_map(
            fn (string $column): string => array_key_exists($column, $binaries) ? "decode(?, 'hex')" : '?',
            $columns,
        ));
        $insert = $destination->prepare("INSERT INTO {$quotedTable} ({$quotedColumns}) VALUES ({$placeholders})");
        $sourceColumns = implode(', ', array_map(fn (string $column): string => $this->quote($sourceDriver, $column), $columns));
        $rows = $source->query('SELECT '.$sourceColumns.' FROM '.$this->quote($sourceDriver, $table));
        $copied = 0;
        $ownsTransaction = ! $destination->inTransaction();

        if ($ownsTransaction) {
            $destination->beginTransaction();
        }

        try {
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $row = array_change_key_case($row);
                $position = 1;

                foreach ($columns as $column) {
                    $value = $row[$column] ?? null;

                    if (array_key_exists($column, $booleans)) {
                        $value = DatabaseEngine::castBoolean($value);
                        $insert->bindValue(
                            $position,
                            $value === null ? null : ($value ? 'true' : 'false'),
                            $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
                        );
                    } elseif (array_key_exists($column, $binaries)) {
                        $insert->bindValue(
                            $position,
                            $value === null ? null : bin2hex((string) $value),
                            $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
                        );
                    } elseif ($value === null) {
                        $insert->bindValue($position, null, PDO::PARAM_NULL);
                    } else {
                        $insert->bindValue($position, $value);
                    }

                    $position++;
                }

                $insert->execute();
                $copied++;
            }

            if ($ownsTransaction) {
                $destination->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $destination->inTransaction()) {
                $destination->rollBack();
            }

            throw new RuntimeException('The '.$table.' rows could not be copied. '.$exception->getMessage(), 0, $exception);
        }

        return $copied;
    }

    /**
     * @return list<string>
     */
    private function columns(PDO $connection, string $driver, string $table): array
    {
        $table = DatabaseEngine::identifier($table);
        $driver = $this->engine($driver);

        if ($driver === 'sqlite') {
            $rows = $connection->query('PRAGMA table_info('.$this->quote($driver, $table).')');

            return array_map(fn (array $row): string => $this->field($row, 'name'), $rows->fetchAll(PDO::FETCH_ASSOC));
        }

        if ($driver === DatabaseEngine::PGSQL) {
            $statement = $connection->prepare(
                "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? ORDER BY ordinal_position"
            );
            $statement->execute([$table]);

            return array_map(fn (array $row): string => $this->field($row, 'column_name'), $statement->fetchAll(PDO::FETCH_ASSOC));
        }

        $statement = $connection->prepare(
            'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position'
        );
        $statement->execute([$table]);

        return array_map(fn (array $row): string => $this->field($row, 'column_name'), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function field(array $row, string $name): string
    {
        $row = array_change_key_case($row);

        return (string) ($row[$name] ?? '');
    }

    private function constraints(PDO $connection, string $driver, bool $enabled): void
    {
        $driver = $this->engine($driver);

        if ($driver === 'sqlite') {
            $connection->exec('PRAGMA foreign_keys = '.($enabled ? 'ON' : 'OFF'));

            return;
        }

        if ($driver === DatabaseEngine::PGSQL) {
            $connection->exec('SET session_replication_role = '.($enabled ? 'origin' : 'replica'));

            return;
        }

        $connection->exec('SET FOREIGN_KEY_CHECKS='.($enabled ? '1' : '0'));
    }

    private function quote(string $driver, string $identifier): string
    {
        if ($this->engine($driver) === 'sqlite') {
            return '"'.DatabaseEngine::identifier($identifier).'"';
        }

        return DatabaseEngine::quote($driver, $identifier);
    }

    private function engine(string $driver): string
    {
        $driver = strtolower(trim($driver));

        if ($driver === 'sqlite') {
            return 'sqlite';
        }

        return DatabaseEngine::normalize($driver === 'mariadb' ? 'mysql' : $driver);
    }
}
