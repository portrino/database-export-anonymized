<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Portrino\DatabaseExportAnonymized\Command\ExportAnonymizedCommand;
use Portrino\DatabaseExportAnonymized\Core\Dump\Exporter;
use Portrino\DatabaseExportAnonymized\Preset\Typo3CorePreset;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ExportAnonymizedCommand::class)]
#[CoversClass(Exporter::class)]
#[CoversClass(Typo3CorePreset::class)]
final class ExportAnonymizedCommandTest extends FunctionalTestCase
{
    private const CONFIG = __DIR__ . '/../Fixtures/database-export-anonymized.php';

    protected array $coreExtensionsToLoad = ['felogin'];

    protected array $testExtensionsToLoad = ['portrino/database-export-anonymized'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/users.csv');
        // EAV table: the meaning of "value" depends on "attribute"
        $connection = $this->getConnectionPool()->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME);
        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS tx_test_attribute ('
            . 'uid int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, attribute varchar(30) NOT NULL, '
            . 'value varchar(255) NOT NULL, payload blob)'
        );
        $connection->executeStatement('DELETE FROM tx_test_attribute');
        $connection->executeStatement(
            'INSERT INTO tx_test_attribute (uid, attribute, value, payload) VALUES '
            . "(1, 'email', 'jane@customer.example', 0x00ff), (2, 'phone', '+49 351 111111', NULL), "
            . "(3, 'newsletter', 'weekly', NULL)"
        );
    }

    #[Test]
    public function dumpContainsNoPersonalDataAndImportsAgain(): void
    {
        [$tester, $dump] = $this->export(['--config' => self::CONFIG]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getErrorOutput());
        foreach (['jane@customer.example', 'john@customer.example', 'boss@customer.example', 'JANESECRET', 'BOSSSECRET', 'janeforgothash', 'bossresettoken', 'janepassword', 'Big Boss'] as $personal) {
            self::assertStringNotContainsString($personal, $dump);
        }
        $this->importDump($dump);

        $jane = $this->row('fe_users', 1);
        self::assertMatchesRegularExpression('/^[^@\s]+@[^@\s]+$/', $jane['email']);
        // the username was the email address, so it becomes the new fake email address
        self::assertSame($jane['email'], $jane['username']);
        self::assertSame('', $jane['mfa']);
        self::assertSame('', $jane['felogin_forgotHash']);
        self::assertSame(Typo3CorePreset::PASSWORD_HASH, $jane['password']);
        self::assertSame(trim($jane['first_name'] . ' ' . $jane['last_name']), $jane['name']);
        // 4-byte UTF-8 survives the round trip
        self::assertSame('Dr. 😀', $jane['title']);

        $john = $this->row('fe_users', 2);
        self::assertNotSame('john', $john['username']);
        self::assertNotSame($john['email'], $john['username']);
        self::assertSame('', $john['telephone']);

        // skipIf from the project config keeps agency accounts unchanged
        self::assertSame('agency-test', $this->row('fe_users', 3)['username']);
        self::assertSame('developer', $this->row('be_users', 2)['username']);
        // the preset keeps TYPO3's CLI user
        self::assertSame('_cli_', $this->row('be_users', 3)['username']);

        // admins are anonymized as well
        $boss = $this->row('be_users', 1);
        self::assertNotSame('boss', $boss['username']);
        self::assertSame('', $boss['mfa']);
        self::assertSame('', $boss['password_reset_token']);

        // EAV: only email and phone rows change, equal originals get equal fakes across tables
        self::assertSame($jane['email'], $this->row('tx_test_attribute', 1)['value']);
        self::assertSame($jane['telephone'], $this->row('tx_test_attribute', 2)['value']);
        self::assertSame('weekly', $this->row('tx_test_attribute', 3)['value']);
        self::assertSame("\x00\xff", $this->row('tx_test_attribute', 1)['payload']);

        // excludeData of the preset: structure only
        self::assertStringContainsString('CREATE TABLE `sys_log`', $dump);
        self::assertStringNotContainsString('INSERT INTO `sys_log`', $dump);
    }

    #[Test]
    public function stderrNamesTheConfigAndWarnsAboutMissingColumns(): void
    {
        [$tester] = $this->export(['--config' => self::CONFIG]);

        self::assertStringContainsString('Using config: ' . realpath(self::CONFIG), $tester->getErrorOutput());
        self::assertStringContainsString('Rule for tx_test_attribute.does_not_exist ignored: column does not exist', $tester->getErrorOutput());
    }

    #[Test]
    public function twoRunsGiveTheSameDump(): void
    {
        self::assertSame($this->export(['--config' => self::CONFIG])[1], $this->export(['--config' => self::CONFIG])[1]);
    }

    #[Test]
    public function excludedTableIsLeftOut(): void
    {
        [$tester, $dump] = $this->export(['--config' => self::CONFIG, '-e' => ['sys_categ*', '[bf]e_groups'], '--exclude-data' => ['tx_test_attribute']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getErrorOutput());
        self::assertStringNotContainsString('`sys_category`', $dump);
        self::assertStringNotContainsString('`be_groups`', $dump);
        self::assertStringNotContainsString('`fe_groups`', $dump);
        self::assertStringContainsString('CREATE TABLE `be_users`', $dump);
        self::assertStringContainsString('CREATE TABLE `tx_test_attribute`', $dump);
        self::assertStringNotContainsString('INSERT INTO `tx_test_attribute`', $dump);
    }

    #[Test]
    public function withoutConfigOnlyThePresetIsAppliedWithAWarning(): void
    {
        [$tester, $dump] = $this->export([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getErrorOutput());
        self::assertStringContainsString('no config file found at ' . Environment::getProjectPath() . '/database-export-anonymized.php or ' . Environment::getConfigPath() . '/system/database-export-anonymized.php', $tester->getErrorOutput());
        self::assertStringNotContainsString('john@customer.example', $dump);
        self::assertStringNotContainsString('boss@customer.example', $dump);
        // the preset has no skipIf
        self::assertStringNotContainsString('dev@portrino.de', $dump);
        // no project config: tx_test_attribute is untouched
        self::assertStringContainsString("'weekly'", $dump);
    }

    #[Test]
    public function configInConfigSystemIsFoundWithoutOption(): void
    {
        $path = Environment::getConfigPath() . '/system/database-export-anonymized.php';
        GeneralUtility::mkdir_deep(dirname($path));
        copy(self::CONFIG, $path);
        try {
            [$tester, $dump] = $this->export([]);
        } finally {
            // the test instance is shared by all tests of this class
            unlink($path);
        }

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getErrorOutput());
        self::assertStringContainsString('Using config: ' . realpath(dirname($path)) . '/database-export-anonymized.php', $tester->getErrorOutput());
        // skipIf of the project config applies
        self::assertStringContainsString('dev@portrino.de', $dump);
    }

    #[Test]
    public function presetRuleOnMissingColumnIsIgnoredSilently(): void
    {
        $connection = $this->getConnectionPool()->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME);
        $connection->executeStatement('ALTER TABLE fe_users DROP COLUMN felogin_forgotHash');
        try {
            [$tester] = $this->export([]);
        } finally {
            // the database is shared by all tests of this class
            $connection->executeStatement("ALTER TABLE fe_users ADD felogin_forgotHash varchar(80) DEFAULT '' NOT NULL");
        }

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getErrorOutput());
        self::assertStringNotContainsString('felogin_forgotHash', $tester->getErrorOutput());
    }

    #[Test]
    public function ruleOnBinaryColumnFails(): void
    {
        [$tester, $dump] = $this->export(['--config' => __DIR__ . '/../Fixtures/binary-rule.php']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('binary columns (blob) can only be emptied', $tester->getErrorOutput());
        self::assertSame('', $dump);
    }

    #[Test]
    public function ruleWithAStringOnANumericColumnFails(): void
    {
        [$tester, $dump] = $this->export(['--config' => __DIR__ . '/../Fixtures/numeric-rule.php']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        // int in TYPO3 12, bigint since 13
        self::assertMatchesRegularExpression('/numeric columns \((big)?int\) only take an int as fixed value/', $tester->getErrorOutput());
        self::assertSame('', $dump);
    }

    #[Test]
    public function unknownConnectionFails(): void
    {
        [$tester] = $this->export(['--connection' => 'Nope']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Database connection "Nope" is not configured', $tester->getErrorOutput());
    }

    /**
     * @param array<string, mixed> $options
     * @return array{CommandTester, string}
     */
    private function export(array $options): array
    {
        $tester = new CommandTester($this->get(CommandRegistry::class)->getCommandByIdentifier('database:export-anonymized'));
        // the command writes the dump to php://output
        ob_start();
        try {
            $tester->execute($options, ['capture_stderr_separately' => true]);
        } finally {
            $dump = (string)ob_get_clean();
        }
        return [$tester, $dump];
    }

    private function importDump(string $dump): void
    {
        $native = $this->getConnectionPool()->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME)->getNativeConnection();
        self::assertInstanceOf(\mysqli::class, $native);
        self::assertTrue($native->multi_query($dump), $native->error);
        while ($native->more_results()) {
            self::assertTrue($native->next_result(), $native->error);
        }
    }

    /**
     * @return array<string, string>
     */
    private function row(string $table, int $uid): array
    {
        $row = $this->getConnectionPool()->getConnectionForTable($table)
            ->select(['*'], $table, ['uid' => $uid])
            ->fetchAssociative();
        self::assertIsArray($row);
        return array_map(static fn(mixed $value): string => (string)$value, $row);
    }
}
