<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Dump;

use Druidfi\Mysqldump\Mysqldump;
use Portrino\DatabaseExportAnonymized\Core\Anonymizer\RowTransformer;
use Portrino\DatabaseExportAnonymized\Core\Anonymizer\ValueAnonymizer;
use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\ColumnRule;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Core\Fake\FakerAdapter;

final readonly class Exporter
{
    /**
     * The types druidfi dumps as hex (hex-blob); a fake value there would break the dump.
     */
    private const BINARY_TYPES = [
        'tinyblob', 'blob', 'mediumblob', 'longblob', 'binary', 'varbinary', 'bit', 'geometry', 'point',
        'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection',
    ];

    /**
     * The types druidfi writes unquoted; a string there would break the dump.
     */
    private const NUMERIC_TYPES = [
        'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'real', 'double', 'float', 'decimal', 'numeric',
    ];

    public function __construct(private DatabaseCredentials $credentials) {}

    /**
     * @param \Closure(string): void $warn receives problems that don't stop the export
     */
    public function export(AnonymizerConfig $config, string $destination, \Closure $warn): void
    {
        // TYPO3 usually runs on mysqli, so a server may lack the PDO driver druidfi needs
        if (!extension_loaded('pdo_mysql')) {
            throw new \RuntimeException('The export needs the PHP extension pdo_mysql, even if TYPO3 uses the mysqli driver', 1764540011);
        }
        $schema = $this->readSchema();
        // druidfi gets exact table names, the patterns are matched here; strval: PHP turns numeric keys into ints
        $tableNames = array_map(strval(...), array_keys($schema));
        $exclude = self::matchTables($tableNames, $config->getExclude());
        $excludeData = self::matchTables($tableNames, $config->getExcludeData());
        $tables = $this->resolveRules($config->getTables(), $schema, [...$exclude, ...$excludeData], $warn);

        $dump = new Mysqldump(
            $this->credentials->dsn,
            $this->credentials->user,
            $this->credentials->password,
            [
                'exclude-tables' => $exclude,
                'no-data' => $excludeData,
                'add-drop-table' => true,
                // keeps dumps of unchanged data byte-identical
                'skip-dump-date' => true,
                'default-character-set' => $this->credentials->charset === 'utf8' ? 'utf8' : 'utf8mb4',
            ],
            $this->pdoOptions(),
        );
        // shortcut: Faker is the only adapter, add a factory once a second one (quidam, PHP 8.4+) exists
        $dump->setTransformTableRowHook(new RowTransformer($tables, new ValueAnonymizer(new FakerAdapter($config->getLocale()))));
        $dump->start($destination);
    }

    /**
     * The tables matching any of the patterns, with fnmatch() like database:export of the TYPO3 Console:
     * `*`, `?`, `[bf]`, `[!x]`, `[a-z]`.
     *
     * @param list<string> $tableNames
     * @param list<string> $patterns
     * @return list<string>
     */
    public static function matchTables(array $tableNames, array $patterns): array
    {
        return array_values(array_filter(
            $tableNames,
            static fn(string $table): bool => array_filter($patterns, static fn(string $pattern): bool => fnmatch($pattern, $table)) !== []
        ));
    }

    /**
     * Drops rules for missing tables and columns (silently for presets) and rejects rules on
     * binary columns.
     *
     * @param array<string, TableRule> $tables
     * @param array<string, array<string, string>> $schema
     * @param list<string> $withoutRows tables whose rows aren't dumped
     * @param \Closure(string): void $warn
     * @return array<string, TableRule>
     */
    private function resolveRules(array $tables, array $schema, array $withoutRows, \Closure $warn): array
    {
        $resolved = [];
        foreach ($tables as $name => $rule) {
            if (in_array($name, $withoutRows, true)) {
                continue;
            }
            if (!isset($schema[$name])) {
                if (!$rule->isPresetOnly()) {
                    $warn(sprintf('Rules for table %s ignored: table does not exist', $name));
                }
                continue;
            }
            $columns = array_values(array_filter(
                $rule->getColumns(),
                static function (ColumnRule $column) use ($name, $schema, $warn): bool {
                    $type = $schema[$name][$column->column] ?? null;
                    if ($type === null) {
                        if (!$column->fromPreset) {
                            $warn(sprintf('Rule for %s.%s ignored: column does not exist', $name, $column->column));
                        }
                        return false;
                    }
                    // druidfi writes an empty binary value as '', anything else as 0x<hex>
                    if (in_array($type, self::BINARY_TYPES, true) && !($column->hasFixed && $column->fixed === '')) {
                        throw new \UnexpectedValueException(
                            sprintf('Rule for %s.%s: binary columns (%s) can only be emptied with fixed: \'\'', $name, $column->column, $type),
                            1764540005
                        );
                    }
                    if (in_array($type, self::NUMERIC_TYPES, true) && !($column->hasFixed && is_int($column->fixed))) {
                        throw new \UnexpectedValueException(
                            sprintf('Rule for %s.%s: numeric columns (%s) only take an int as fixed value', $name, $column->column, $type),
                            1764540010
                        );
                    }
                    return true;
                }
            ));
            $resolved[$name] = $rule->withColumns($columns);
        }
        return $resolved;
    }

    /**
     * @return array<string, array<string, string>> table => column => lower-case data type
     */
    private function readSchema(): array
    {
        $pdo = new \PDO($this->credentials->dsn, $this->credentials->user, $this->credentials->password, $this->pdoOptions());
        $statement = $pdo->query(
            'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
        );
        $schema = [];
        foreach ($statement !== false ? $statement->fetchAll(\PDO::FETCH_NUM) : [] as $row) {
            if (is_array($row) && is_string($row[0] ?? null) && is_string($row[1] ?? null) && is_string($row[2] ?? null)) {
                $schema[$row[0]][$row[1]] = strtolower($row[2]);
            }
        }
        return $schema;
    }

    /**
     * @return array<int, mixed>
     */
    private function pdoOptions(): array
    {
        // druidfi 2.x defaults to persistent connections
        return [\PDO::ATTR_PERSISTENT => false, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION] + $this->credentials->pdoOptions;
    }
}
