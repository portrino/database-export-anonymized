<?php

declare(strict_types=1);

use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;

return AnonymizerConfig::create()
    ->table('tx_test_attribute', fn(TableRule $t): TableRule => $t->column('payload', 'sentence'));
