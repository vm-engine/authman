<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use MaxMind\Db\Reader;
use Throwable;
use VmEngine\Authman\Contracts\CountryDatabase;

/**
 * A GeoLite2/GeoIP2 Country file, opened on first use and kept open for the request (or the
 * Octane worker). A missing or broken file means "unknown", never an error at sign-in.
 */
final class MaxMindCountryDatabase implements CountryDatabase
{
    private Reader|false|null $reader = null;

    public function __construct(private readonly string $path) {}

    public function country(string $ip): ?string
    {
        $reader = $this->reader();

        if ($reader === false) {
            return null;
        }

        try {
            $record = $reader->get($ip);
        } catch (Throwable) {
            return null;
        }

        $code = data_get($record, 'country.iso_code') ?? data_get($record, 'registered_country.iso_code');

        return is_string($code) ? strtoupper($code) : null;
    }

    private function reader(): Reader|false
    {
        if ($this->reader !== null) {
            return $this->reader;
        }

        if (! is_file($this->path)) {
            return $this->reader = false;
        }

        try {
            return $this->reader = new Reader($this->path);
        } catch (Throwable $exception) {
            report($exception);

            return $this->reader = false;
        }
    }
}
