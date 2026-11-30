<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Core\Fake;

use Faker\Factory;
use Faker\Generator;

final readonly class FakerAdapter implements FakeValueGeneratorInterface
{
    // One instance for the whole run: Generator::__destruct() reseeds mt_rand randomly
    private Generator $faker;

    public function __construct(string $locale)
    {
        $this->faker = Factory::create($locale);
    }

    public function generate(string $type, string $seed): string
    {
        // Faker 1.x only draws from the global mt_rand(); the command is its own CLI process
        $this->faker->seed((int)hexdec(bin2hex(substr($seed, 0, 4))));

        return match ($type) {
            'firstName' => $this->faker->firstName(),
            'lastName' => $this->faker->lastName(),
            'name' => $this->faker->name(),
            'userName' => $this->faker->userName(),
            'safeEmail' => $this->faker->safeEmail(),
            'phoneNumber' => $this->faker->phoneNumber(),
            'streetAddress' => $this->faker->streetAddress(),
            'postcode' => $this->faker->postcode(),
            'city' => $this->faker->city(),
            'company' => $this->faker->company(),
            'url' => $this->faker->url(),
            'iban' => $this->faker->iban(),
            'ipv4' => $this->faker->ipv4(),
            'sentence' => $this->faker->sentence(),
            default => throw new \InvalidArgumentException(sprintf('Unknown fake value type "%s"', $type), 1764540001),
        };
    }
}
