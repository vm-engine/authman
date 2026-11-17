<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;

final class UserLoggedIn
{
    use Dispatchable;

    public function __construct(public readonly AuthmanUser $user, public readonly LoginChannel $channel) {}
}
