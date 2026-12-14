<?php

namespace App\Support;

/**
 * MySQL TLS options for a remote database. An empty CA leaves the connection unchanged.
 */
class MysqlTls
{
    /**
     * @return array<int, bool|string>
     */
    public static function options(?string $ca, mixed $verify = true): array
    {
        if (! extension_loaded('pdo_mysql')) {
            return [];
        }

        $ca = trim((string) $ca);

        if ($ca === '') {
            return [];
        }

        if ($verify === null || $verify === '') {
            $verify = true;
        }

        return [
            self::attribute('ATTR_SSL_CA') => $ca,
            self::attribute('ATTR_SSL_VERIFY_SERVER_CERT') => filter_var($verify, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private static function attribute(string $name): int
    {
        if (PHP_VERSION_ID >= 80500) {
            return constant('Pdo\\Mysql::'.$name);
        }

        return constant('PDO::MYSQL_'.$name);
    }
}
