<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Config;

use Portrino\DatabaseExportAnonymized\Core\Anonymizer\ValueAnonymizer;

final readonly class ColumnRule
{
    /**
     * @param string|null $type one of FakeValueGeneratorInterface::TYPES
     * @param (\Closure(array<string, mixed>, array<string, mixed>): string)|null $derive
     * @param (\Closure(array<string, mixed>, array<string, mixed>): bool)|null $when
     */
    public function __construct(
        public string $column,
        public ?string $type,
        public ?\Closure $derive,
        public bool $hasFixed,
        public string|int|null $fixed,
        public bool $unique,
        public string $group,
        public ?\Closure $when,
        public bool $fromPreset,
    ) {}

    /**
     * @param array<string, mixed> $row the row with the columns of earlier rules already replaced
     * @param array<string, mixed> $original the row as read from the database
     */
    public function matches(array $row, array $original): bool
    {
        return $this->when === null || ($this->when)($row, $original);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $original
     */
    public function apply(array $row, array $original, ValueAnonymizer $anonymizer): mixed
    {
        $value = $original[$this->column];
        // An empty field holds no personal data
        if ($value === null || $value === '') {
            return $value;
        }
        if ($this->hasFixed) {
            return $this->fixed;
        }
        if ($this->derive !== null) {
            return ($this->derive)($row, $original);
        }
        // Values come from PDO as string, int or float
        assert(is_scalar($value) && $this->type !== null);
        return $anonymizer->fake($this->type, $this->group, (string)$value, $this->unique);
    }
}
