<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Dump;

final readonly class DatabaseCredentials
{
    /**
     * @param string $dsn a PDO MySQL DSN including dbname
     * @param array<int, mixed> $pdoOptions
     */
    public function __construct(
        public string $dsn,
        public string $user,
        public string $password,
        public string $charset = 'utf8mb4',
        public array $pdoOptions = [],
    ) {}
}
