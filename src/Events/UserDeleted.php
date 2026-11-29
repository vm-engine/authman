<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;

final class UserDeleted
{
    use Dispatchable;

    /**
     * @param  bool  $permanent  the row is gone, not in the trash
     */
    public function __construct(public readonly AuthmanUser $user, public readonly bool $permanent = false) {}
}
