<?php

declare(strict_types=1);

namespace VmEngine\Authman\Tests\Fixtures;

use HosseinHezami\PermissionManager\Traits\PermissionTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use VmEngine\Authman\Concerns\HasAuthman;
use VmEngine\Authman\Contracts\AuthmanUser;

class User extends Authenticatable implements AuthmanUser, MustVerifyEmail, PasskeyUser
{
    use HasAuthman, Notifiable, PasskeyAuthenticatable, PermissionTrait, SoftDeletes, TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }
}
