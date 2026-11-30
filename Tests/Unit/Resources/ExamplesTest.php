<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Tests\Unit\Resources;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;

#[CoversNothing]
final class ExamplesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function examples(): iterable
    {
        foreach (glob(dirname(__DIR__, 3) . '/Resources/Private/Examples/*.php') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('examples')]
    public function exampleIsAValidConfig(string $file): void
    {
        self::assertNotSame([], AnonymizerConfig::fromFile($file)->getTables());
    }
}
