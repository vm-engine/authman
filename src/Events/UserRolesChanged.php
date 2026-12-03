<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;

final class UserRolesChanged
{
    use Dispatchable;

    /**
     * @param  list<string>  $before  role slugs, sorted
     * @param  list<string>  $after
     */
    public function __construct(public readonly AuthmanUser $user, public readonly array $before, public readonly array $after) {}
}
