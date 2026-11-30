<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Tests\Unit\Core\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Portrino\DatabaseExportAnonymized\Core\Anonymizer\ValueAnonymizer;
use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\ColumnRule;
use Portrino\DatabaseExportAnonymized\Core\Config\PresetInterface;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Core\Fake\FakerAdapter;

#[CoversClass(TableRule::class)]
#[CoversClass(ColumnRule::class)]
#[CoversClass(AnonymizerConfig::class)]
final class TableRuleTest extends TestCase
{
    private ValueAnonymizer $anonymizer;

    protected function setUp(): void
    {
        $this->anonymizer = new ValueAnonymizer(new FakerAdapter('en_US'));
    }

    #[Test]
    public function skipIfKeepsTheRowUnchanged(): void
    {
        $rule = (new TableRule('fe_users'))
            ->skipIf(static fn(array $row): bool => str_ends_with((string)$row['email'], '@agency.example'))
            ->column('email', 'safeEmail');

        $row = ['email' => 'test@agency.example'];
        self::assertSame($row, $rule->apply($row, $this->anonymizer));
        self::assertNotSame('real@customer.example', $rule->apply(['email' => 'real@customer.example'], $this->anonymizer)['email']);
    }

    #[Test]
    public function rowConditionPicksTheRuleForAnEavValue(): void
    {
        $rule = (new TableRule('wp_usermeta'))
            ->column('meta_value', 'safeEmail', when: static fn(array $row): bool => $row['meta_key'] === 'billing_email')
            ->column('meta_value', fixed: '', when: static fn(array $row): bool => $row['meta_key'] === 'session_tokens');

        $email = $rule->apply(['meta_key' => 'billing_email', 'meta_value' => 'jane@customer.example'], $this->anonymizer);
        $tokens = $rule->apply(['meta_key' => 'session_tokens', 'meta_value' => 'a:1:{}'], $this->anonymizer);
        $other = $rule->apply(['meta_key' => 'show_admin_bar_front', 'meta_value' => 'true'], $this->anonymizer);

        self::assertStringNotContainsString('customer.example', (string)$email['meta_value']);
        self::assertStringContainsString('@', (string)$email['meta_value']);
        self::assertSame('', $tokens['meta_value']);
        self::assertSame('true', $other['meta_value']);
    }

    #[Test]
    public function derivedValueSeesReplacedAndOriginalRow(): void
    {
        $rule = (new TableRule('fe_users'))
            ->column('email', 'safeEmail')
            ->column(
                'username',
                static fn(array $row): string => (string)$row['email'],
                when: static fn(array $row, array $original): bool => $original['username'] === $original['email']
            )
            ->column('username', 'userName');

        $asEmail = $rule->apply(['email' => 'jane@customer.example', 'username' => 'jane@customer.example'], $this->anonymizer);
        $plain = $rule->apply(['email' => 'john@customer.example', 'username' => 'john'], $this->anonymizer);

        self::assertSame($asEmail['email'], $asEmail['username']);
        self::assertNotSame('john', $plain['username']);
        self::assertNotSame($plain['email'], $plain['username']);
    }

    #[Test]
    public function emptyValuesStayEmpty(): void
    {
        $rule = (new TableRule('fe_users'))->column('email', 'safeEmail')->column('www', fixed: 'x');

        self::assertSame(['email' => null, 'www' => ''], $rule->apply(['email' => null, 'www' => ''], $this->anonymizer));
    }

    #[Test]
    public function projectRulesReplacePresetRulesOfTheSameColumnInPlace(): void
    {
        $preset = new class implements PresetInterface {
            public function apply(AnonymizerConfig $config): void
            {
                $config->table('fe_users', static fn(TableRule $t): TableRule => $t
                    ->column('first_name', 'firstName')
                    ->column('name', static fn(array $row): string => (string)$row['first_name']));
            }
        };
        $tables = AnonymizerConfig::create()
            ->withPresets($preset)
            ->table('fe_users', static fn(TableRule $t): TableRule => $t->column('first_name', fixed: 'Fixed'))
            ->getTables();

        $row = $tables['fe_users']->apply(['first_name' => 'Jane', 'name' => 'Jane'], $this->anonymizer);

        // the derived name sees the project's first_name, not the real one
        self::assertSame(['first_name' => 'Fixed', 'name' => 'Fixed'], $row);
        self::assertFalse($tables['fe_users']->isPresetOnly());
    }

    #[Test]
    public function unknownTypeIsRejected(): void
    {
        $this->expectExceptionCode(1764540003);
        (new TableRule('fe_users'))->column('email', 'email');
    }

    #[Test]
    public function typeAndFixedAreExclusive(): void
    {
        $this->expectExceptionCode(1764540002);
        (new TableRule('fe_users'))->column('email', 'safeEmail', fixed: '');
    }
}
