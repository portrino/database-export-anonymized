<?php

$config = \TYPO3\CodingStandards\CsFixerConfig::create();
$config->getFinder()->in(['Classes', 'Configuration', 'Tests']);
$config->setCacheFile(__DIR__ . '/../.Build/.php-cs-fixer.cache');
return $config;
