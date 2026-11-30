<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Tests\Unit\Command;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Portrino\DatabaseExportAnonymized\Command\ExportAnonymizedCommand;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ExportAnonymizedCommand::class)]
final class ExportAnonymizedCommandTest extends TestCase
{
    #[Test]
    public function withoutComposerDependenciesTheCommandFailsWithAClearMessage(): void
    {
        // Another process, whose autoloader hides druidfi like a classic mode installation would
        $script = sprintf(
            'require %s; $loaders = spl_autoload_functions(); array_map(spl_autoload_unregister(...), $loaders);'
            . ' spl_autoload_register(static function (string $class) use ($loaders): void {'
            . ' if (!str_starts_with($class, "Druidfi\\\\")) { foreach ($loaders as $loader) { $loader($class); } } });'
            . ' $tester = new %s(new %s("database:export-anonymized"));'
            . ' echo $tester->execute([], ["capture_stderr_separately" => true]), PHP_EOL, $tester->getErrorOutput();',
            var_export(dirname((string)(new \ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php', true),
            CommandTester::class,
            ExportAnonymizedCommand::class,
        );

        $output = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1');

        self::assertStringStartsWith('1' . PHP_EOL, $output);
        self::assertStringContainsString('install the extension with Composer', $output);
    }
}
