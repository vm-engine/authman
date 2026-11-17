<?php

declare(strict_types=1);

use VmEngine\Authman\Support\PermissionCatalog;

it('lists authman\'s own abilities in the Access group, labelled', function (): void {
    $entries = collect(app(PermissionCatalog::class)->entries())->keyBy('ability');

    expect($entries['authman.access'])->toMatchArray(['group' => 'Access', 'resource' => 'authman', 'action' => 'access', 'label' => 'Open the access admin'])
        ->and($entries['authman.roles.update'])->toMatchArray(['resource' => 'authman.roles', 'action' => 'update', 'label' => 'Update · Roles']);
});

it('skips groups for packages that are not installed', function (): void {
    expect(collect(app(PermissionCatalog::class)->groups())->pluck('name')->all())->toBe(['Access']);
});

it('builds matrix groups from host-declared abilities, labels optional', function (): void {
    config(['authman.permissions' => [
        'Shop' => ['shop.orders.read', 'shop.orders.refund' => 'Refund orders', 'shop.export', 'shop.orders.create'],
        'Empty' => [],
    ]]);

    $groups = app(PermissionCatalog::class)->groups();

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['name'])->toBe('Shop')
        ->and($groups[0]['slug'])->toBe('shop')
        ->and($groups[0]['actions'])->toBe(['read', 'create', 'export', 'refund'])
        ->and($groups[0]['resources'][0])->toBe(['key' => 'shop.orders', 'label' => 'Orders', 'abilities' => ['read' => 'shop.orders.read', 'refund' => 'shop.orders.refund', 'create' => 'shop.orders.create']])
        ->and($groups[0]['resources'][1]['label'])->toBe(__('authman::authman.matrix_general'))
        ->and(collect(app(PermissionCatalog::class)->entries())->firstWhere('ability', 'shop.orders.refund')['label'])->toBe('Refund orders');
});

it('splits abilities into resource and action', function (): void {
    expect(PermissionCatalog::split('webms.page.publish.update'))->toBe(['webms.page.publish', 'update'])
        ->and(PermissionCatalog::split('fm.manage'))->toBe(['fm', 'manage'])
        ->and(PermissionCatalog::split('standalone'))->toBe(['standalone', 'access'])
        ->and(PermissionCatalog::resourceLabel('webms.article.section'))->toBe('Article Section');
});
