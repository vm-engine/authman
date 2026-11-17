<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

/**
 * __() typed as string: a translation line, or the key when the line is missing or an array.
 */
final class Translate
{
    /**
     * @param  array<string, mixed>  $replace
     */
    public static function line(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }
}
