<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Permission;
use Livewire\Livewire;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\RolePermissions;

beforeEach(function (): void {
    config(['authman.permissions' => ['Shop' => ['shop.read', 'shop.create', 'shop.update', 'shop.delete'], 'Reports' => ['reports.view']]]);
    $this->artisan('authman:sync-permissions');
    $this->actingAs(grantAbilities(makeUser(), 'authman.access', 'authman.roles.read', 'authman.roles.create', 'authman.roles.update', 'shop.read', 'shop.create', 'shop.update', 'shop.delete', 'reports.view'));
});

it('creates a role with a slug from its name and the chosen permissions', function (): void {
    Livewire::test('authman::admin.role-form')
        ->set('name', 'Shop Clerk')
        ->assertSet('slug', 'shop-clerk')
        ->set('permissions', ['shop.read', 'shop.create'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('authman.admin.roles.edit', 'shop-clerk'));

    $role = Role::query()->where('slug', 'shop-clerk')->firstOrFail();
    expect(app(RolePermissions::class)->granted($role))->toEqualCanonicalizing(['shop.read', 'shop.create']);
});

it('rejects a taken or malformed slug', function (): void {
    Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form')->set('name', 'X')->set('slug', 'clerk')->call('save')->assertHasErrors('slug');
    Livewire::test('authman::admin.role-form')->set('name', 'X')->set('slug', 'not a slug')->call('save')->assertHasErrors('slug');
});

it('edits name and permissions but never the slug', function (): void {
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form', ['role' => $role])
        ->set('name', 'Senior Clerk')
        ->set('slug', 'changed')
        ->set('permissions', ['reports.view'])
        ->call('save')
        ->assertHasNoErrors();

    expect($role->fresh()->name)->toBe('Senior Clerk')
        ->and($role->fresh()->slug)->toBe('clerk')
        ->and(app(RolePermissions::class)->granted($role->fresh()))->toBe(['reports.view']);
});

it('shows a parent\'s permissions as inherited and never stores them on the child', function (): void {
    $manager = Role::query()->create(['name' => 'Manager', 'slug' => 'manager']);
    $manager->assignPermission(['shop.read', 'shop.delete']);
    $clerk = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form', ['role' => $clerk])
        ->set('parent', 'manager')
        ->assertSet('inheritedAbilities', ['shop.read', 'shop.delete'])
        ->set('permissions', ['shop.read', 'shop.update'])
        ->call('save')
        ->assertHasNoErrors();

    expect($clerk->fresh()->inherits()->pluck('slug')->all())->toBe(['manager'])
        ->and(app(RolePermissions::class)->granted($clerk->fresh()))->toBe(['shop.update']);
});

it('refuses an inheritance loop', function (): void {
    $a = Role::query()->create(['name' => 'A', 'slug' => 'a']);
    Role::query()->create(['name' => 'B', 'slug' => 'b'])->inheritFrom('a');

    Livewire::test('authman::admin.role-form', ['role' => $a])->set('parent', 'b')->call('save')->assertHasErrors('parent');

    expect($a->fresh()->inherits()->count())->toBe(0);
});

it('only accepts a parent the form offers: not a system role, not itself', function (): void {
    Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
    $clerk = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form', ['role' => $clerk])->set('parent', 'super-admin')->call('save')->assertHasErrors('parent');
    Livewire::test('authman::admin.role-form', ['role' => $clerk])->set('parent', 'clerk')->call('save')->assertHasErrors('parent');

    expect($clerk->fresh()->inherits()->count())->toBe(0);
});

it('keeps permissions given outside the catalog', function (): void {
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);
    Permission::query()->create(['route' => 'hand.made']);
    $role->assignPermission('hand.made');

    Livewire::test('authman::admin.role-form', ['role' => $role])->set('permissions', ['shop.read'])->call('save');

    expect($role->fresh()->permissions()->pluck('route')->sort()->values()->all())->toBe(['hand.made', 'shop.read']);
});

it('toggles a whole row and a whole group', function (): void {
    Livewire::test('authman::admin.role-form')
        ->call('toggleRow', 'shop')
        ->assertSet('permissions', ['shop.read', 'shop.create', 'shop.update', 'shop.delete'])
        ->call('toggleRow', 'shop')
        ->assertSet('permissions', [])
        ->call('toggleGroup', 'reports')
        ->assertSet('permissions', ['reports.view']);
});

it('does not let system roles be edited', function (): void {
    $super = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);

    Livewire::test('authman::admin.role-form', ['role' => $super])->assertSet('system', true)->call('save')->assertForbidden();
});

it('checks create, read and update permissions', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'reader@example.test']), 'authman.access', 'authman.roles.read'));
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form')->assertForbidden();
    Livewire::test('authman::admin.role-form', ['role' => $role])->assertOk()->call('save')->assertForbidden();
});

it('serves the edit page by slug', function (): void {
    Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    $this->get(route('authman.admin.roles.edit', 'clerk'))->assertOk()->assertSee('Clerk')->assertSee(__('authman::authman.matrix_all'));
});

it('shows the matrix in the app language with a select-all box per row and group', function (): void {
    app()->setLocale('id');
    $clerk = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form', ['role' => $clerk])
        ->assertSee('Semua')
        ->assertSeeHtml("toggleRow('shop')")
        ->assertSeeHtml("toggleGroup('shop')");
});
