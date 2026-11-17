<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console\Patchers;

/**
 * Removes the starter kit's profile.edit and security.edit route definitions, which authman
 * serves itself under the same names and paths.
 */
final class SettingsRoutesPatcher
{
    public static function patch(string $source): string
    {
        return (string) preg_replace(
            "/^[ \\t]*Route::[^;]*->name\\('(?:profile|security)\\.edit'\\);[ \\t]*\\R(?:[ \\t]*\\R)?/m",
            '',
            $source,
        );
    }
}
