<?php

declare(strict_types=1);

namespace VmEngine\Authman\Models;

use HosseinHezami\PermissionManager\Models\Role as BaseRole;
use VmEngine\WireUtil\WithDeleteToken;

/**
 * The permission manager's role, plus a delete token and the rules for deleting it.
 * Same table; the permission manager keeps using its own class for relations.
 */
final class Role extends BaseRole
{
    use WithDeleteToken;

    protected $table = 'roles';

    public function isSystem(): bool
    {
        return (bool) $this->getAttribute('is_system')
            || $this->getAttribute('slug') === config('permission-manager.super_admin.role_slug', 'super-admin');
    }

    /**
     * Why the role can't be deleted (a translation key), or null when it can.
     */
    public function deletionBlocker(): ?string
    {
        return match (true) {
            $this->isSystem() => 'authman::authman.role_blocked_system',
            $this->users()->exists() => 'authman::authman.role_blocked_users',
            $this->children()->exists() => 'authman::authman.role_blocked_children',
            default => null,
        };
    }
}
