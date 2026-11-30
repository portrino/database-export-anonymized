<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Anonymizer;

use Portrino\DatabaseExportAnonymized\Core\Fake\FakeValueGeneratorInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class ValueAnonymizer
{
    private const MAX_ATTEMPTS = 10;

    /**
     * @var array<string, array<string, string>> group => fake => original, for unique rules
     */
    private array $taken = [];

    /**
     * @var array<string, array<string, string>> group => original => fake, for unique rules
     */
    private array $assigned = [];

    public function __construct(private readonly FakeValueGeneratorInterface $generator) {}

    public function fake(string $type, string $group, string $original, bool $unique): string
    {
        // A value a unique rule already resolved keeps its fake in every other column of the group
        if (isset($this->assigned[$group][$original])) {
            return $this->assigned[$group][$original];
        }
        $fake = $this->generator->generate($type, Seed::for($group, $original));
        if (!$unique) {
            return $fake;
        }

        for ($attempt = 1; $this->isTakenByOther($group, $fake, $original) && $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $fake = $this->generator->generate($type, Seed::for($group, $original . "\0" . $attempt));
        }
        if ($this->isTakenByOther($group, $fake, $original)) {
            // Never abort a running dump: make the value unique with a deterministic suffix
            $fake = self::withSuffix($fake, Seed::for($group, $original));
        }

        $this->taken[$group][$fake] = $original;
        $this->assigned[$group][$original] = $fake;
        return $fake;
    }

    private function isTakenByOther(string $group, string $fake, string $original): bool
    {
        return isset($this->taken[$group][$fake]) && $this->taken[$group][$fake] !== $original;
    }

    private static function withSuffix(string $fake, string $seed): string
    {
        $suffix = bin2hex((new Randomizer(new Xoshiro256StarStar($seed)))->getBytes(4));
        $at = strrpos($fake, '@');
        return $at === false
            ? $fake . '-' . $suffix
            : substr($fake, 0, $at) . '.' . $suffix . substr($fake, $at);
    }
}
