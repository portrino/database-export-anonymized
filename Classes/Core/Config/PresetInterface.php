<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Config;

interface PresetInterface
{
    public function apply(AnonymizerConfig $config): void;
}
