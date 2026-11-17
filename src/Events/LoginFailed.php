<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;

final class LoginFailed
{
    use Dispatchable;

    public function __construct(
        public readonly LoginChannel $channel,
        public readonly LoginFailureReason $reason,
        public readonly ?AuthmanUser $user,
        public readonly ?string $login,
        public readonly ?string $ip,
    ) {}
}
