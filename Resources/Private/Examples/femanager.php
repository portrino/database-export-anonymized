<?php

declare(strict_types=1);

/*
 * Example rules for EXT:femanager, which extends fe_users (the typo3-core preset already
 * covers the core columns) and logs changes. Copy the table() calls into your own
 * database-export-anonymized.php and check the columns against your installation:
 * rules on missing columns are reported as warnings on stderr.
 */

use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Preset\Typo3CorePreset;

return AnonymizerConfig::create()
    ->withPresets(new Typo3CorePreset())
    ->table('fe_users', fn(TableRule $t): TableRule => $t
        ->column('date_of_birth', fixed: 0)
        // serialized pending changes, may hold the old and new personal data
        ->column('tx_femanager_changerequest', fixed: ''))
    // the log references the user by uid; its texts may quote personal data
    ->excludeData('tx_femanager_domain_model_log');
