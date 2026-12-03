<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Http\Request;
use Locale;
use VmEngine\Authman\Contracts\CountryDatabase;

/**
 * The country a request comes from, for sign-in attempts and activity entries.
 */
final class GeoIp
{
    public function __construct(private readonly CountryDatabase $database) {}

    public function forRequest(Request $request): ?string
    {
        if (config('authman.geoip.cloudflare')) {
            $header = strtoupper((string) $request->header('CF-IPCountry'));

            // XX: unknown; T1: Tor.
            if (preg_match('/^[A-Z]{2}$/', $header) === 1 && ! in_array($header, ['XX', 'T1'], true)) {
                return $header;
            }
        }

        $ip = (string) $request->ip();

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        return $this->database->country($ip);
    }

    /**
     * "Indonesia" for "ID", in the app's language when PHP has intl; the code otherwise.
     */
    public static function countryName(string $code): string
    {
        if (! class_exists(Locale::class)) {
            return $code;
        }

        $name = Locale::getDisplayRegion('-'.$code, app()->getLocale());

        return is_string($name) && $name !== '' ? $name : $code;
    }
}
