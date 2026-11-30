<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())
    ->addPathToScan(__DIR__ . '/../Classes', isDev: false)
    ->addPathToScan(__DIR__ . '/../Tests', isDev: true)
    // PDO's MySQL driver is only referenced by the "mysql:" DSN
    ->ignoreErrorsOnExtension('ext-pdo_mysql', [ErrorType::UNUSED_DEPENDENCY]);
