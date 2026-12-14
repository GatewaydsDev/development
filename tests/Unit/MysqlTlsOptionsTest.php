<?php

use App\Support\MysqlTls;

test('mysql tls stays off until a certificate authority is configured', function () {
    expect(MysqlTls::options(null))->toBe([])
        ->and(MysqlTls::options(''))->toBe([])
        ->and(MysqlTls::options('   '))->toBe([]);
});

test('mysql tls verifies the server certificate when a certificate authority is set', function () {
    if (! extension_loaded('pdo_mysql')) {
        expect(MysqlTls::options('/etc/ssl/certs/ca-certificates.crt'))->toBe([]);

        return;
    }

    $ca = PHP_VERSION_ID >= 80500 ? constant('Pdo\\Mysql::ATTR_SSL_CA') : PDO::MYSQL_ATTR_SSL_CA;
    $verify = PHP_VERSION_ID >= 80500
        ? constant('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT')
        : PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT;

    expect(MysqlTls::options('/etc/ssl/certs/ca-certificates.crt'))->toBe([
        $ca => '/etc/ssl/certs/ca-certificates.crt',
        $verify => true,
    ])->and(MysqlTls::options('/etc/ssl/certs/ca-certificates.crt', 'false'))->toBe([
        $ca => '/etc/ssl/certs/ca-certificates.crt',
        $verify => false,
    ]);
});
