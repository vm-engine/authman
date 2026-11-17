<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;

final class EmailChanged
{
    use Dispatchable;

    public function __construct(
        public readonly AuthmanUser $user,
        public readonly string $oldEmail,
        public readonly string $newEmail,
    ) {}
}
