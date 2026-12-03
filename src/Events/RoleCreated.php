<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Models\Role;

final class RoleCreated
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $attributes  name, description, parent and permissions as saved
     */
    public function __construct(public readonly Role $role, public readonly array $attributes) {}
}
