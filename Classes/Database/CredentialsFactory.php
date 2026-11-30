<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Database;

use Portrino\DatabaseExportAnonymized\Core\Dump\DatabaseCredentials;

final class CredentialsFactory
{
    /**
     * DBAL mysqli SSL parameters and the PDO attributes they map to
     */
    private const MYSQLI_SSL_PARAMS = [
        'ssl_key' => 'SSL_KEY',
        'ssl_cert' => 'SSL_CERT',
        'ssl_ca' => 'SSL_CA',
        'ssl_capath' => 'SSL_CAPATH',
        'ssl_cipher' => 'SSL_CIPHER',
    ];

    /**
     * Reads TYPO3_CONF_VARS directly: the same for DBAL 3 (TYPO3 12) and DBAL 4 (TYPO3 13/14).
     */
    public static function fromConnection(string $name): DatabaseCredentials
    {
        $confVars = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $params = is_array($confVars) && is_array($confVars['DB'] ?? null) && is_array($confVars['DB']['Connections'] ?? null)
            ? ($confVars['DB']['Connections'][$name] ?? null)
            : null;
        if (!is_array($params)) {
            throw new \InvalidArgumentException(sprintf('Database connection "%s" is not configured', $name), 1764540006);
        }
        $driver = self::param($params, 'driver');
        if (!in_array($driver, ['mysqli', 'pdo_mysql'], true)) {
            throw new \InvalidArgumentException(
                sprintf('Database connection "%s" uses driver "%s", only mysqli and pdo_mysql (MySQL/MariaDB) are supported', $name, $driver),
                1764540007
            );
        }

        $charset = self::param($params, 'charset', 'utf8mb4');
        $dsn = ['dbname' => self::param($params, 'dbname'), 'charset' => $charset];
        if (self::param($params, 'unix_socket') !== '') {
            $dsn['unix_socket'] = self::param($params, 'unix_socket');
        } else {
            $dsn['host'] = self::param($params, 'host', 'localhost');
            $dsn['port'] = self::param($params, 'port', '3306');
        }

        $pdoOptions = [];
        if ($driver === 'pdo_mysql' && is_array($params['driverOptions'] ?? null)) {
            $pdoOptions = array_filter($params['driverOptions'], is_int(...), ARRAY_FILTER_USE_KEY);
        }
        foreach (self::MYSQLI_SSL_PARAMS as $param => $attribute) {
            if ($driver === 'mysqli' && self::param($params, $param) !== '') {
                $pdoOptions[self::intConstant(PHP_VERSION_ID >= 80400 ? 'Pdo\\Mysql::ATTR_' . $attribute : 'PDO::MYSQL_ATTR_' . $attribute)] = self::param($params, $param);
            }
        }

        return new DatabaseCredentials(
            dsn: 'mysql:' . implode(';', array_map(
                static fn(string $key, string $value): string => $key . '=' . $value,
                array_keys($dsn),
                $dsn
            )),
            user: self::param($params, 'user'),
            password: self::param($params, 'password'),
            charset: $charset,
            pdoOptions: $pdoOptions,
        );
    }

    /**
     * @param array<mixed> $params
     */
    private static function param(array $params, string $key, string $default = ''): string
    {
        $value = $params[$key] ?? $default;
        return is_scalar($value) ? (string)$value : $default;
    }

    private static function intConstant(string $name): int
    {
        $value = constant($name);
        return is_int($value) ? $value : throw new \LogicException(sprintf('%s is not an int constant', $name), 1764540009);
    }
}
