<?php

declare(strict_types=1);

/*
 * Example rules for EXT:tt_address. Copy the table() call into your own
 * database-export-anonymized.php and check the columns against your installation:
 * rules on missing columns are reported as warnings on stderr.
 */

use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Preset\Typo3CorePreset;

return AnonymizerConfig::create()
    ->withPresets(new Typo3CorePreset())
    ->table('tt_address', fn(TableRule $t): TableRule => $t
        ->column('first_name', 'firstName', group: 'firstName')
        ->column('middle_name', 'firstName', group: 'firstName')
        ->column('last_name', 'lastName', group: 'lastName')
        ->column('name', 'name')
        ->column('email', 'safeEmail', group: 'email')
        ->column('phone', 'phoneNumber', group: 'phone')
        ->column('mobile', 'phoneNumber', group: 'phone')
        ->column('fax', 'phoneNumber', group: 'phone')
        ->column('www', 'url')
        ->column('address', 'streetAddress')
        ->column('zip', 'postcode')
        ->column('city', 'city')
        ->column('company', 'company')
        ->column('birthday', fixed: 0)
        ->column('description', fixed: '')
        ->column('skype', fixed: '')
        ->column('twitter', fixed: '')
        ->column('facebook', fixed: '')
        ->column('linkedin', fixed: ''));
