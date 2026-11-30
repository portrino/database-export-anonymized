<?php

/***************************************************************
 * Extension Manager/Repository config file for ext: "database_export_anonymized"
 ***************************************************************/

$EM_CONF[$_EXTKEY] = [
    'title' => 'Anonymized Database Export',
    'description' => 'Exports the TYPO3 database to stdout like database:export, with personal data replaced by fake data. Composer installations only.',
    'category' => 'be',
    'state' => 'beta',
    'author' => 'portrino GmbH',
    'author_email' => 'dev@portrino.de',
    'author_company' => 'portrino GmbH',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-14.3.99',
        ],
    ],
];
