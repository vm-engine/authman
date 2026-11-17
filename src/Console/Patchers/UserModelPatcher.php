<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console\Patchers;

/**
 * Adds HasAuthman + PermissionTrait and "implements AuthmanUser" to a User model's source.
 */
final class UserModelPatcher
{
    private const IMPORTS = [
        'HosseinHezami\\PermissionManager\\Traits\\PermissionTrait',
        'VmEngine\\Authman\\Concerns\\HasAuthman',
        'VmEngine\\Authman\\Contracts\\AuthmanUser',
    ];

    /**
     * The patched source (unchanged when already patched), or null when the file doesn't
     * look like a model this patcher can edit safely.
     */
    public static function patch(string $source): ?string
    {
        if (str_contains($source, 'HasAuthman')) {
            return $source;
        }

        if (preg_match('/^(?:final\s+)?class\s+User\b[^\n{]*/m', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        [$declaration, $offset] = $match[0];
        $declaration = rtrim($declaration);
        $patchedDeclaration = str_contains($declaration, ' implements ')
            ? $declaration.', AuthmanUser'
            : $declaration.' implements AuthmanUser';

        $head = substr($source, 0, $offset);
        $body = $patchedDeclaration.substr($source, $offset + strlen($declaration));

        $body = (string) preg_replace('/^([ \t]+)use\s+([A-Z][\w\\\\]*(?:\s*,\s*[A-Z][\w\\\\]*)*)\s*;/m', '$1use $2, HasAuthman, PermissionTrait;', $body, 1, $count);

        if ($count === 0) {
            $body = (string) preg_replace('/\{/', "{\n    use HasAuthman, PermissionTrait;\n", $body, 1);
        }

        $imports = implode("\n", array_map(
            static fn (string $class): string => "use {$class};",
            array_filter(self::IMPORTS, static fn (string $class): bool => ! str_contains($head, "use {$class};")),
        ));

        if (preg_match_all('/^use [^;]+;[ \t]*$/m', $head, $uses, PREG_OFFSET_CAPTURE) > 0) {
            $last = $uses[0][count($uses[0]) - 1];
            $at = $last[1] + strlen($last[0]);
            $head = substr($head, 0, $at)."\n".$imports.substr($head, $at);
        } elseif (preg_match('/^namespace [^;]+;[ \t]*$/m', $head, $namespace, PREG_OFFSET_CAPTURE) === 1) {
            $at = $namespace[0][1] + strlen($namespace[0][0]);
            $head = substr($head, 0, $at)."\n\n".$imports.substr($head, $at);
        } else {
            return null;
        }

        return $head.$body;
    }
}
