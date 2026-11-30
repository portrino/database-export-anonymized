<?php

declare(strict_types=1);

use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Preset\Typo3CorePreset;

return AnonymizerConfig::create()
    ->withLocale('de_DE')
    ->withPresets(new Typo3CorePreset())
    ->table('fe_users', fn(TableRule $t): TableRule => $t
        ->skipIf(fn(array $row): bool => str_ends_with((string)$row['email'], '@portrino.de')))
    ->table('be_users', fn(TableRule $t): TableRule => $t
        ->skipIf(fn(array $row): bool => str_ends_with((string)$row['email'], '@portrino.de')))
    ->table('tx_test_attribute', fn(TableRule $t): TableRule => $t
        ->column('value', 'safeEmail', group: 'email', when: fn(array $row): bool => $row['attribute'] === 'email')
        ->column('value', 'phoneNumber', group: 'phone', when: fn(array $row): bool => $row['attribute'] === 'phone')
        ->column('does_not_exist', fixed: ''));
