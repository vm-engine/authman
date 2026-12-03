<?php

declare(strict_types=1);

namespace VmEngine\Authman\Contracts;

/**
 * Where GeoIp looks up a public IP address. Bind your own (another provider, a cache) to
 * replace the MaxMind file.
 */
interface CountryDatabase
{
    /**
     * ISO 3166-1 alpha-2 code, or null when unknown.
     */
    public function country(string $ip): ?string;
}
