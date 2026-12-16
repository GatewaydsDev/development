<?php

namespace App\Services\Database;

use App\Support\DatabaseEngine;
use InvalidArgumentException;
use PDO;
use PDOException;

class GatewayDatabase
{
    public function connect(string $driver, string $host, string $port, string $database, string $username, string $password): PDO
    {
        if (! DatabaseEngine::extensionLoaded($driver)) {
            throw new InvalidArgumentException('The '.DatabaseEngine::extension($driver).' PHP extension is required for '.$driver.'.');
        }

        try {
            return new PDO(
                $this->dsn($driver, $host, $port, $database),
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 3,
                ],
            );
        } catch (PDOException $exception) {
            throw new PDOException($this->hide($exception->getMessage(), $password), (int) $exception->getCode());
        }
    }

    public function exists(PDO $connection, string $driver, string $database): bool
    {
        $statement = $connection->prepare(DatabaseEngine::existsSql($driver));
        $statement->execute([DatabaseEngine::identifier($database)]);

        return $statement->fetchColumn() !== false;
    }

    public function create(string $driver, string $host, string $port, string $database, string $username, string $password): bool
    {
        $database = DatabaseEngine::identifier($database);
        $maintenance = $this->connect($driver, $host, $port, DatabaseEngine::maintenanceDatabase($driver), $username, $password);

        if ($this->exists($maintenance, $driver, $database)) {
            return false;
        }

        $maintenance->exec(DatabaseEngine::createSql($driver, $database));

        return true;
    }

    public function dsn(string $driver, string $host, string $port, string $database): string
    {
        $driver = DatabaseEngine::normalize($driver);
        $host = $this->host($host);
        $port = $this->port($port);
        $database = DatabaseEngine::identifier($database);

        if ($driver === DatabaseEngine::PGSQL) {
            return "pgsql:host={$host};port={$port};dbname={$database};connect_timeout=15;sslmode=".DatabaseEngine::sslMode($host);
        }

        return "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
    }

    public function host(string $host): string
    {
        $host = trim($host);

        if (! preg_match('/^[A-Za-z0-9_.:-]+$/', $host)) {
            throw new InvalidArgumentException('The database host is not valid.');
        }

        return $host;
    }

    public function port(string $port): string
    {
        if (! preg_match('/^[0-9]{1,5}$/', $port)) {
            throw new InvalidArgumentException('The database port is not valid.');
        }

        return $port;
    }

    public function hide(string $message, string $password): string
    {
        if ($password === '') {
            return $message;
        }

        return str_replace($password, '[hidden]', $message);
    }
}
