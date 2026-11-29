<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;

final class UserUpdated
{
    use Dispatchable;

    public function __construct(public readonly AuthmanUser $user) {}
}
