<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Tests\Unit\Core\Anonymizer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Portrino\DatabaseExportAnonymized\Core\Anonymizer\ValueAnonymizer;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Core\Fake\FakerAdapter;
use Portrino\DatabaseExportAnonymized\Core\Fake\FakeValueGeneratorInterface;

#[CoversClass(ValueAnonymizer::class)]
#[CoversClass(FakerAdapter::class)]
final class ValueAnonymizerTest extends TestCase
{
    #[Test]
    public function sameOriginalGivesSameFakeAcrossTablesWithinARun(): void
    {
        $anonymizer = new ValueAnonymizer(new FakerAdapter('de_DE'));
        $users = (new TableRule('fe_users'))->column('email', 'safeEmail', unique: true, group: 'email');
        $attributes = (new TableRule('tx_shop_customer_attribute'))
            ->column('value', 'safeEmail', group: 'email', when: static fn(array $row): bool => $row['attribute'] === 'email')
            ->column('value', 'phoneNumber', when: static fn(array $row): bool => $row['attribute'] === 'phone');

        $first = $users->apply(['email' => 'jane@customer.example'], $anonymizer);
        // other values in between move the mt_rand state on
        $users->apply(['email' => 'john@customer.example'], $anonymizer);
        $attributes->apply(['attribute' => 'phone', 'value' => '+49 351 123456'], $anonymizer);
        $attribute = $attributes->apply(['attribute' => 'email', 'value' => 'jane@customer.example'], $anonymizer);

        self::assertNotSame('jane@customer.example', $first['email']);
        self::assertSame($first['email'], $attribute['value']);
    }

    #[Test]
    public function sameOriginalGivesSameFakeInANewRun(): void
    {
        $fake = static fn(): string => (new ValueAnonymizer(new FakerAdapter('de_DE')))
            ->fake('lastName', 'lastName', 'Mustermann', false);

        self::assertSame($fake(), $fake());
    }

    #[Test]
    public function uniqueValuesStayUniqueWhenTheGeneratorCollides(): void
    {
        $constant = new class implements FakeValueGeneratorInterface {
            public function generate(string $type, string $seed): string
            {
                return 'same@example.org';
            }
        };
        $anonymizer = new ValueAnonymizer($constant);

        $first = $anonymizer->fake('safeEmail', 'email', 'a@customer.example', true);
        $second = $anonymizer->fake('safeEmail', 'email', 'b@customer.example', true);

        self::assertSame('same@example.org', $first);
        self::assertMatchesRegularExpression('/^same\.[0-9a-f]{8}@example\.org$/', $second);
        self::assertSame($second, $anonymizer->fake('safeEmail', 'email', 'b@customer.example', true));
    }
}
