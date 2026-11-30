<?php

declare(strict_types=1);

/*
 * Example rules for EXT:powermail. Copy the table() calls into your own
 * database-export-anonymized.php and check the columns against your installation:
 * rules on missing columns are reported as warnings on stderr.
 */

use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;
use Portrino\DatabaseExportAnonymized\Preset\Typo3CorePreset;

return AnonymizerConfig::create()
    ->withPresets(new Typo3CorePreset())
    ->table('tx_powermail_domain_model_mail', fn(TableRule $t): TableRule => $t
        ->column('sender_name', 'name')
        ->column('sender_mail', 'safeEmail', group: 'email')
        ->column('sender_ip', 'ipv4')
        ->column('user_agent', fixed: '')
        ->column('body', fixed: '')
        ->column('marketing_referer_domain', fixed: '')
        ->column('marketing_referer', fixed: '')
        ->column('marketing_page_funnel', fixed: ''))
    // Answers only reference their field by uid, the field type isn't known in the row:
    // every answer is replaced. Checkbox answers are serialized arrays and become plain text.
    ->table('tx_powermail_domain_model_answer', fn(TableRule $t): TableRule => $t
        ->column('value', 'sentence'));
