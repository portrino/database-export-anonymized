<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Anonymizer;

final class Seed
{
    /**
     * 32 raw bytes: equal group and original value give equal seeds, across tables and runs.
     */
    public static function for(string $group, string $original): string
    {
        return hash('sha256', $group . "\0" . $original, true);
    }
}
