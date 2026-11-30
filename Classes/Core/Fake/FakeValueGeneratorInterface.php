<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Fake;

/**
 * Produces a fake value of a given type, fully determined by the seed.
 *
 * The seed is 32 raw bytes, so an implementation can feed it straight into
 * \Random\Engine\Xoshiro256StarStar.
 */
interface FakeValueGeneratorInterface
{
    /**
     * The types a config may use; every implementation has to support all of them.
     */
    public const TYPES = [
        'firstName',
        'lastName',
        'name',
        'userName',
        'safeEmail',
        'phoneNumber',
        'streetAddress',
        'postcode',
        'city',
        'company',
        'url',
        'iban',
        'ipv4',
        'sentence',
    ];

    public function generate(string $type, string $seed): string;
}
