<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Validation\Rules\Password;

/**
 * The one-line password rule shown under password fields, from the app's Password::defaults().
 */
final class PasswordHint
{
    public static function text(): string
    {
        $min = (fn (): int => $this->min)->call(Password::default());

        return Translate::line('authman::authman.password_hint', ['min' => $min]);
    }
}
