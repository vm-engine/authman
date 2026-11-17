<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Permission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use VmEngine\Authman\AuthmanServiceProvider;
use VmEngine\Authman\Models\Role;

/**
 * Run authman's register() again with the host's cache.serializable_classes set to $value.
 */
function registerWithSerializableClasses(mixed $value): mixed
{
    config(['cache.serializable_classes' => $value]);
    (new AuthmanServiceProvider(app()))->register();

    return config('cache.serializable_classes');
}

it('lets the permission manager\'s cached Collection be unserialized', function (mixed $host, mixed $expected): void {
    expect(registerWithSerializableClasses($host))->toBe($expected);
})->with([
    'Laravel 13 default (false)' => [false, [Collection::class]],
    'host allowlist' => [['App\\Data\\Report'], ['App\\Data\\Report', Collection::class]],
    'already allowed' => [[Collection::class], [Collection::class]],
    'every class allowed (true)' => [true, true],
    'not configured (null)' => [null, null],
]);

it('keeps the permission manager\'s role cache working on a serializing store', function (): void {
    registerWithSerializableClasses(false);
    config(['cache.default' => 'file']);
    Cache::flush();
    Permission::query()->create(['route' => 'shop.read']);
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);
    $role->assignPermission('shop.read');

    $role->fresh()->getAllPermissions(); // fills the cache

    expect($role->fresh()->getAllPermissions()->all())->toBe(['shop.read']); // reads it back

    Cache::flush();
});
