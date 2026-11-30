<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Config;

use Portrino\DatabaseExportAnonymized\Core\Anonymizer\ValueAnonymizer;
use Portrino\DatabaseExportAnonymized\Core\Fake\FakeValueGeneratorInterface;

final class TableRule
{
    /**
     * @var list<\Closure(array<string, mixed>): bool>
     */
    private array $skipIf = [];

    /**
     * @var list<ColumnRule>
     */
    private array $columns = [];

    public function __construct(
        public readonly string $table,
        private readonly bool $fromPreset = false,
    ) {}

    /**
     * Rows for which the condition is true are exported unchanged.
     *
     * @param \Closure(array<string, mixed>): bool $condition
     */
    public function skipIf(\Closure $condition): self
    {
        $this->skipIf[] = $condition;
        return $this;
    }

    /**
     * Rules of a column run in definition order, the first one whose `when` matches wins.
     *
     * @param string|(\Closure(array<string, mixed>, array<string, mixed>): string)|null $type a fake value type
     *        or a closure deriving the value from the row so far and the original row
     * @param (\Closure(array<string, mixed>, array<string, mixed>): bool)|null $when
     */
    public function column(
        string $column,
        string|\Closure|null $type = null,
        bool $unique = false,
        ?string $group = null,
        string|int|null $fixed = null,
        ?\Closure $when = null,
    ): self {
        if (($type === null) === ($fixed === null)) {
            throw new \InvalidArgumentException(
                sprintf('Rule for %s.%s needs exactly one of a type or a fixed value', $this->table, $column),
                1764540002
            );
        }
        if (is_string($type) && !in_array($type, FakeValueGeneratorInterface::TYPES, true)) {
            throw new \InvalidArgumentException(
                sprintf('Rule for %s.%s: unknown type "%s", use one of %s', $this->table, $column, $type, implode(', ', FakeValueGeneratorInterface::TYPES)),
                1764540003
            );
        }
        $this->columns[] = new ColumnRule(
            column: $column,
            type: is_string($type) ? $type : null,
            derive: $type instanceof \Closure ? $type : null,
            hasFixed: $fixed !== null,
            fixed: $fixed,
            unique: $unique,
            group: $group ?? (is_string($type) ? $type : $this->table . '.' . $column),
            when: $when,
            fromPreset: $this->fromPreset,
        );
        return $this;
    }

    /**
     * @return list<ColumnRule>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * True if nothing in this rule comes from the project config.
     */
    public function isPresetOnly(): bool
    {
        return $this->skipIf === [] && array_filter($this->columns, static fn(ColumnRule $c): bool => !$c->fromPreset) === [];
    }

    /**
     * @param list<ColumnRule> $columns
     */
    public function withColumns(array $columns): self
    {
        $clone = clone $this;
        $clone->columns = $columns;
        return $clone;
    }

    /**
     * Merges the rules of several table() calls; a column with rules from the project config
     * loses all preset rules, the project rules take the place of the first preset rule.
     *
     * @param non-empty-list<self> $rules
     */
    public static function merge(array $rules): self
    {
        $merged = new self($rules[0]->table);
        $project = [];
        foreach ($rules as $rule) {
            $merged->skipIf = [...$merged->skipIf, ...$rule->skipIf];
            foreach ($rule->columns as $column) {
                if (!$column->fromPreset) {
                    $project[$column->column][] = $column;
                }
            }
        }
        foreach ($rules as $rule) {
            foreach ($rule->columns as $column) {
                if (!isset($project[$column->column])) {
                    $merged->columns[] = $column;
                } elseif ($project[$column->column] !== []) {
                    array_push($merged->columns, ...$project[$column->column]);
                    $project[$column->column] = [];
                }
            }
        }
        return $merged;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function apply(array $row, ValueAnonymizer $anonymizer): array
    {
        foreach ($this->skipIf as $condition) {
            if ($condition($row)) {
                return $row;
            }
        }
        $original = $row;
        $done = [];
        foreach ($this->columns as $rule) {
            if (isset($done[$rule->column]) || !$rule->matches($row, $original)) {
                continue;
            }
            $row[$rule->column] = $rule->apply($row, $original, $anonymizer);
            $done[$rule->column] = true;
        }
        return $row;
    }
}
