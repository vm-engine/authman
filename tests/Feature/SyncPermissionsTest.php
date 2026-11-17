<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Permission;
use HosseinHezami\PermissionManager\Models\PermissionGroup;

beforeEach(fn () => config(['authman.permissions' => [
    'Shop' => ['shop.orders.read', 'shop.orders.refund' => 'Refund orders'],
    'Reports' => ['reports.view'],
]]));

it('writes the catalog to the permission manager', function (): void {
    $this->artisan('authman:sync-permissions')->assertSuccessful();

    $refund = Permission::query()->where('route', 'shop.orders.refund')->firstOrFail();
    expect($refund->name)->toBe('Refund orders')
        ->and($refund->resource)->toBe('shop.orders')
        ->and($refund->action)->toBe('refund')
        ->and($refund->group?->name)->toBe('Shop')
        ->and($refund->metadata)->toBe(['source' => 'authman'])
        ->and(PermissionGroup::query()->orderBy('sort_order')->pluck('slug')->all())->toBe(['shop', 'reports']);
});

it('is safe to run again and picks up label changes', function (): void {
    $this->artisan('authman:sync-permissions');
    config(['authman.permissions.Shop' => ['shop.orders.read' => 'See orders', 'shop.orders.refund' => 'Refund orders']]);

    $this->artisan('authman:sync-permissions')->assertSuccessful();

    expect(Permission::query()->count())->toBe(3)
        ->and(Permission::query()->where('route', 'shop.orders.read')->value('name'))->toBe('See orders');
});

it('prunes only permissions it created that are no longer declared', function (): void {
    $this->artisan('authman:sync-permissions');
    Permission::query()->create(['route' => 'hand.made']);
    Permission::query()->create(['route' => 'system.thing', 'is_system' => true, 'metadata' => ['source' => 'authman']]);
    config(['authman.permissions' => ['Shop' => ['shop.orders.read']]]);

    $this->artisan('authman:sync-permissions')->assertSuccessful();
    expect(Permission::query()->where('route', 'reports.view')->exists())->toBeTrue();

    $this->artisan('authman:sync-permissions', ['--prune' => true])->assertSuccessful();
    expect(Permission::query()->pluck('route')->sort()->values()->all())->toBe(['hand.made', 'shop.orders.read', 'system.thing']);
});
