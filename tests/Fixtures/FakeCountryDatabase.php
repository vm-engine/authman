<?php

declare(strict_types=1);

namespace VmEngine\Authman\Tests\Fixtures;

use VmEngine\Authman\Contracts\CountryDatabase;

/**
 * Countries by IP, for tests: $this->app->instance(CountryDatabase::class, new FakeCountryDatabase([...])).
 */
final class FakeCountryDatabase implements CountryDatabase
{
    /** @var list<string> */
    public array $lookups = [];

    /**
     * @param  array<string, string>  $countries
     */
    public function __construct(private readonly array $countries = []) {}

    public function country(string $ip): ?string
    {
        $this->lookups[] = $ip;

        return $this->countries[$ip] ?? null;
    }
}
