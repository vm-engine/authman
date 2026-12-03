<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Contracts\AuthmanUser;

final class UserPermissionsChanged
{
    use Dispatchable;

    /**
     * @param  array<string, string>  $before  ability => "allow" or "deny", plus " until Y-m-d" when it expires
     * @param  array<string, string>  $after
     */
    public function __construct(public readonly AuthmanUser $user, public readonly array $before, public readonly array $after) {}
}
