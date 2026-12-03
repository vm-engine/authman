<?php

declare(strict_types=1);

namespace VmEngine\Authman\Events;

use Illuminate\Foundation\Events\Dispatchable;
use VmEngine\Authman\Models\Role;

final class RoleUpdated
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $before  name, description, parent and permissions before the save
     * @param  array<string, mixed>  $after  the same, after it (equal when nothing changed)
     */
    public function __construct(public readonly Role $role, public readonly array $before, public readonly array $after) {}
}
