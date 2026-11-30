<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Anonymizer;

use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;

/**
 * The row hook of druidfi/mysqldump-php 2.x: it has to return the row with the same keys,
 * returning null would not drop the row but break the INSERT statement.
 */
final readonly class RowTransformer
{
    /**
     * @param array<string, TableRule> $tables
     */
    public function __construct(
        private array $tables,
        private ValueAnonymizer $anonymizer,
    ) {}

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function __invoke(string $table, array $row): array
    {
        return isset($this->tables[$table]) ? $this->tables[$table]->apply($row, $this->anonymizer) : $row;
    }
}
