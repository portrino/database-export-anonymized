<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Tests\Unit\Core\Dump;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Dump\DatabaseCredentials;
use Portrino\DatabaseExportAnonymized\Core\Dump\Exporter;

#[CoversClass(Exporter::class)]
final class ExporterTest extends TestCase
{
    #[Test]
    public function exportWithoutPdoMysqlFailsWithAClearMessage(): void
    {
        // php -n loads no ini files, so shared extensions like pdo_mysql are missing
        $modules = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -n -m');
        if (preg_match('/^pdo_mysql$/mi', $modules) === 1) {
            self::markTestSkipped('pdo_mysql is compiled into this PHP binary');
        }
        $script = sprintf(
            'require %s; (new %s(new %s("mysql:host=db;dbname=x", "u", "p")))->export(%s::create(), "php://output", static fn () => null);',
            var_export(dirname((string)(new \ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php', true),
            Exporter::class,
            DatabaseCredentials::class,
            AnonymizerConfig::class,
        );

        $output = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($script) . ' 2>&1');

        self::assertStringContainsString('The export needs the PHP extension pdo_mysql', $output);
    }

    #[Test]
    #[TestWith(['cf_*', 'cf_pages', true])]
    #[TestWith(['cf_*', 'cache_pages', false])]
    #[TestWith(['tx_*_tmp', 'tx_news_tmp', true])]
    #[TestWith(['sys_log', 'sys_log', true])]
    #[TestWith(['sys_log', 'sys_logs', false])]
    #[TestWith(['fe_session?', 'fe_sessions', true])]
    #[TestWith(['[bf]e_sessions', 'be_sessions', true])]
    #[TestWith(['[bf]e_sessions', 'fe_sessions', true])]
    #[TestWith(['[bf]e_sessions', 'xe_sessions', false])]
    #[TestWith(['[!b]e_users', 'fe_users', true])]
    #[TestWith(['[!b]e_users', 'be_users', false])]
    #[TestWith(['a.b', 'axb', false])]
    public function matchTablesMatchesLikeTheTypo3Console(string $pattern, string $table, bool $matches): void
    {
        self::assertSame($matches ? [$table] : [], Exporter::matchTables([$table], [$pattern]));
    }
}
