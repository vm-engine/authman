<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Permission;
use Illuminate\Support\Facades\Cache;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\RolePermissions;

beforeEach(function (): void {
    config(['authman.permissions' => ['Shop' => ['shop.read', 'shop.create', 'shop.update', 'shop.delete']]]);
    $this->artisan('authman:sync-permissions');
});

function shopRole(string $slug = 'clerk'): Role
{
    return Role::query()->create(['name' => ucfirst($slug), 'slug' => $slug]);
}

it('saves exactly the selected catalog abilities', function (): void {
    $role = shopRole();

    app(RolePermissions::class)->save($role, ['shop.read', 'shop.create', 'not.in.catalog']);
    expect(app(RolePermissions::class)->granted($role->fresh()))->toEqualCanonicalizing(['shop.read', 'shop.create']);

    app(RolePermissions::class)->save($role->fresh(), ['shop.update']);
    expect(app(RolePermissions::class)->granted($role->fresh()))->toBe(['shop.update']);
});

it('leaves permissions outside the catalog alone', function (): void {
    $role = shopRole();
    Permission::query()->create(['route' => 'hand.made']);
    $role->assignPermission('hand.made');

    app(RolePermissions::class)->save($role->fresh(), ['shop.read']);

    expect($role->fresh()->permissions()->pluck('route')->sort()->values()->all())->toBe(['hand.made', 'shop.read']);
});

it('reports what a parent gives and never stores it on the child', function (): void {
    $parent = shopRole('manager');
    $parent->assignPermission(['shop.read', 'shop.delete']);
    $child = shopRole('clerk');
    $child->inheritFrom('manager');

    expect(app(RolePermissions::class)->inheritedFrom($parent))->toEqualCanonicalizing(['shop.read', 'shop.delete'])
        ->and(app(RolePermissions::class)->inheritedFrom(null))->toBe([]);

    app(RolePermissions::class)->save($child->fresh(), ['shop.read', 'shop.update']);

    expect(app(RolePermissions::class)->granted($child->fresh()))->toBe(['shop.update'])
        ->and(app(RolePermissions::class)->inherited($child->fresh()))->toEqualCanonicalizing(['shop.read', 'shop.delete']);
});

it('lists catalog abilities that were never synced', function (): void {
    config(['authman.permissions.Shop' => ['shop.read', 'shop.export']]);

    expect(app(RolePermissions::class)->unsynced())->toBe(['shop.export']);
});

it('refuses to delete system roles, roles in use and inherited roles', function (): void {
    $parent = shopRole('manager');
    shopRole('clerk')->inheritFrom('manager');
    $inUse = shopRole('cashier');
    makeUser()->assignRole('cashier');

    expect(Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin'])->deletionBlocker())->toBe('authman::authman.role_blocked_system')
        ->and($inUse->deletionBlocker())->toBe('authman::authman.role_blocked_users')
        ->and($parent->deletionBlocker())->toBe('authman::authman.role_blocked_children')
        ->and(shopRole('free')->deletionBlocker())->toBeNull();
});

it('reads inherited abilities correctly with a serializing cache store', function (): void {
    // Laravel 13 refuses to unserialize objects by default; the permission manager caches a Collection.
    config(['cache.default' => 'file', 'cache.serializable_classes' => false]);
    Cache::flush();
    $parent = shopRole('manager');
    $parent->assignPermission(['shop.read', 'shop.delete']);

    app(RolePermissions::class)->inheritedFrom($parent->fresh());

    expect(app(RolePermissions::class)->inheritedFrom($parent->fresh()))->toEqualCanonicalizing(['shop.read', 'shop.delete']);

    Cache::flush();
});
