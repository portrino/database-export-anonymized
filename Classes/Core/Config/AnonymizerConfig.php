<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Config;

final class AnonymizerConfig
{
    private string $locale = 'en_US';

    /**
     * @var list<string>
     */
    private array $exclude = [];

    /**
     * @var list<string>
     */
    private array $excludeData = [];

    /**
     * @var array<string, non-empty-list<TableRule>>
     */
    private array $tables = [];

    private bool $applyingPreset = false;

    public static function create(): self
    {
        return new self();
    }

    public static function fromFile(string $path): self
    {
        $config = (static fn(): mixed => require $path)();
        if (!$config instanceof self) {
            throw new \UnexpectedValueException(
                sprintf('Config file %s has to return an instance of %s', $path, self::class),
                1764540004
            );
        }
        return $config;
    }

    public function withLocale(string $locale): self
    {
        $this->locale = $locale;
        return $this;
    }

    public function withPresets(PresetInterface ...$presets): self
    {
        $this->applyingPreset = true;
        try {
            foreach ($presets as $preset) {
                $preset->apply($this);
            }
        } finally {
            $this->applyingPreset = false;
        }
        return $this;
    }

    /**
     * Tables left out of the dump completely; fnmatch() patterns like `cf_*` or `[bf]e_sessions`.
     */
    public function exclude(string ...$patterns): self
    {
        $this->exclude = [...$this->exclude, ...array_values($patterns)];
        return $this;
    }

    /**
     * Tables dumped without their rows; fnmatch() patterns like `cf_*` or `[bf]e_sessions`.
     */
    public function excludeData(string ...$patterns): self
    {
        $this->excludeData = [...$this->excludeData, ...array_values($patterns)];
        return $this;
    }

    /**
     * @param \Closure(TableRule): mixed $configure
     */
    public function table(string $table, \Closure $configure): self
    {
        $rule = new TableRule($table, $this->applyingPreset);
        $configure($rule);
        $this->tables[$table][] = $rule;
        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * @return list<string>
     */
    public function getExclude(): array
    {
        return $this->exclude;
    }

    /**
     * @return list<string>
     */
    public function getExcludeData(): array
    {
        return $this->excludeData;
    }

    /**
     * @return array<string, TableRule>
     */
    public function getTables(): array
    {
        return array_map(TableRule::merge(...), $this->tables);
    }
}
