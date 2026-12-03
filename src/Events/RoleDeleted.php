<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Models\Role;

final class RoleDeleted
{
    use Dispatchable;

    public function __construct(public readonly Role $role) {}
}
