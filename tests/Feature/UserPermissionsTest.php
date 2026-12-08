<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\UserPermissions;

beforeEach(function (): void {
    config(['authman.permissions' => ['Shop' => ['shop.read', 'shop.create', 'shop.delete']]]);
    $this->artisan('authman:sync-permissions');
});

it('reads what roles grant, inherited ones included', function (): void {
    Role::query()->create(['name' => 'Manager', 'slug' => 'manager'])->assignPermission('shop.delete');
    $clerk = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);
    $clerk->assignPermission('shop.read');
    $clerk->inheritFrom('manager');
    $joe = makeUser();
    $joe->assignRole('clerk');

    expect(app(UserPermissions::class)->fromRoles($joe))->toEqualCanonicalizing(['shop.read', 'shop.delete']);
});

it('allows and denies on top of roles, with expiry, and can() follows', function (): void {
    Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk'])->assignPermission('shop.read');
    $joe = makeUser();
    $joe->assignRole('clerk');

    app(UserPermissions::class)->save($joe, [
        ['ability' => 'shop.read', 'effect' => 'deny', 'expires_at' => ''],
        ['ability' => 'shop.create', 'effect' => 'allow', 'expires_at' => now()->addDay()->toDateString()],
        ['ability' => 'not.in.catalog', 'effect' => 'allow', 'expires_at' => ''],
    ]);

    expect(Gate::forUser($joe->fresh())->allows('shop.read'))->toBeFalse()
        ->and(Gate::forUser($joe->fresh())->allows('shop.create'))->toBeTrue()
        ->and(app(UserPermissions::class)->overrides($joe))->toHaveCount(2);

    $this->travel(3)->days();

    expect(Gate::forUser($joe->fresh())->allows('shop.create'))->toBeFalse()
        ->and(app(UserPermissions::class)->overrides($joe))->toBe([['ability' => 'shop.read', 'effect' => 'deny', 'expires_at' => '']]);
});

it('cycles cells and saves overrides from the screen', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.permissions', 'shop.read', 'shop.create'));
    $joe = makeUser(['email' => 'joe@example.test']);

    Livewire::test('authman::admin.user-permissions', ['user' => (string) $joe->id])
        ->call('cycle', 'shop.read')->assertSet('overrides', [['ability' => 'shop.read', 'effect' => 'allow', 'expires_at' => '']])
        ->call('cycle', 'shop.read')->assertSet('overrides.0.effect', 'deny')
        ->call('cycle', 'shop.read')->assertSet('overrides', [])
        ->call('cycle', 'shop.create')
        ->set('overrides.0.expires_at', now()->subDay()->toDateString())
        ->call('save')->assertHasErrors('overrides.0.expires_at')
        ->set('overrides.0.expires_at', '')
        ->call('save')->assertHasNoErrors();

    expect(Gate::forUser($joe->fresh())->allows('shop.create'))->toBeTrue();
});

it('refuses your own permissions, and a super admin\'s to a non super admin', function (): void {
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.permissions');
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    $this->actingAs($admin);

    Livewire::test('authman::admin.user-permissions', ['user' => (string) $admin->id])->assertForbidden();
    Livewire::test('authman::admin.user-permissions', ['user' => (string) $root->id])->assertForbidden();
});

it('needs authman.users.permissions', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.read'));
    $joe = makeUser(['email' => 'joe@example.test']);

    $this->get(route('authman.admin.users.permissions', $joe->id))->assertForbidden();
});
