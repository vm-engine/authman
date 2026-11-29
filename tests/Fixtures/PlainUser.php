<?php

declare(strict_types=1);

namespace VmEngine\Authman\Tests\Fixtures;

use HosseinHezami\PermissionManager\Traits\PermissionTrait;
use Illuminate\Foundation\Auth\User as Authenticatable;
use VmEngine\Authman\Concerns\HasAuthman;
use VmEngine\Authman\Contracts\AuthmanUser;

/**
 * A user model without SoftDeletes: no trash, deleting is permanent.
 */
class PlainUser extends Authenticatable implements AuthmanUser
{
    use HasAuthman, PermissionTrait;

    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
