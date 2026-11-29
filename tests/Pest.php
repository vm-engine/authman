<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Notifications\EmailOtpCode;
use VmEngine\Authman\Tests\Fixtures\User;
use VmEngine\Authman\Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');

/**
 * A verified user with password "password".
 *
 * @param  array<string, mixed>  $attributes
 */
function makeUser(array $attributes = []): User
{
    $user = new User;
    $user->forceFill([
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'password' => 'password',
        'email_verified_at' => now(),
        ...$attributes,
    ])->save();

    return $user->fresh() ?? $user;
}

/**
 * The last email OTP code sent to $user (requires Notification::fake()).
 */
function sentOtpCode(User $user): string
{
    $code = '';
    Notification::assertSentTo(
        $user,
        EmailOtpCode::class,
        function (EmailOtpCode $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        },
    );

    return $code;
}

/**
 * POST the Fortify login form.
 *
 * @param  array<string, mixed>  $extra
 */
function postLogin(string $login, string $password = 'password', array $extra = []): TestResponse
{
    return test()->post(route('login.store'), ['login' => $login, 'password' => $password, ...$extra]);
}

/**
 * Give $user a fresh role holding exactly $abilities (creating the permission rows).
 */
function grantAbilities(User $user, string ...$abilities): User
{
    foreach ($abilities as $ability) {
        Permission::query()->firstOrCreate(['route' => $ability]);
    }

    $role = Role::query()->create(['name' => 'Granted', 'slug' => 'granted-'.Str::lower(Str::random(8))]);
    $role->assignPermission($abilities);
    $user->assignRole($role->slug);

    return $user->fresh() ?? $user;
}

/**
 * A verified user holding the super-admin role (created on first use).
 *
 * @param  array<string, mixed>  $attributes
 */
function makeSuperAdmin(array $attributes = []): User
{
    Role::query()->firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin', 'is_system' => true]);
    $user = makeUser($attributes);
    $user->assignRole('super-admin');

    return $user->fresh() ?? $user;
}
