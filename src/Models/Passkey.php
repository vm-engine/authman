<?php

declare(strict_types=1);

namespace VmEngine\Authman\Models;

use Laravel\Passkeys\Passkey as BasePasskey;
use VmEngine\WireUtil\WithDeleteToken;

/**
 * laravel/passkeys' model plus a session-bound delete token, so the security screen removes
 * passkeys without ever printing their ids. Registered with Passkeys::usePasskeyModel().
 */
final class Passkey extends BasePasskey
{
    use WithDeleteToken;
}
