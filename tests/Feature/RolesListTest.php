<?php

declare(strict_types=1);

use Livewire\Livewire;
use VmEngine\Authman\Models\Role;

function rolesAdmin(string ...$extra): void
{
    test()->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.roles.read', ...$extra));
}

it('needs authman.roles.read', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access'));

    Livewire::test('authman::admin.roles')->assertForbidden();
});

it('lists roles with their user counts and filters them', function (): void {
    rolesAdmin();
    Role::query()->create(['name' => 'Editor', 'slug' => 'editor']);
    Role::query()->create(['name' => 'Author', 'slug' => 'author']);
    makeUser()->assignRole('editor');

    $this->get(route('authman.admin.roles.index'))->assertOk()->assertSee('Editor')->assertSee('Author');

    Livewire::test('authman::admin.roles')->set('search', 'edit')->assertSee('Editor')->assertDontSee('Author');
});

it('deletes a free role by token and refuses blocked ones', function (): void {
    rolesAdmin('authman.roles.delete');
    $free = Role::query()->create(['name' => 'Free', 'slug' => 'free'])->fresh();
    $used = Role::query()->create(['name' => 'Used', 'slug' => 'used'])->fresh();
    makeUser()->assignRole('used');

    Livewire::test('authman::admin.roles')->call('delete', $used->delete_token);
    Livewire::test('authman::admin.roles')->call('delete', 'forged');
    expect(Role::query()->whereIn('slug', ['free', 'used'])->count())->toBe(2);

    Livewire::test('authman::admin.roles')->call('delete', $free->delete_token);
    expect(Role::query()->where('slug', 'free')->exists())->toBeFalse();
});

it('needs authman.roles.delete to delete', function (): void {
    rolesAdmin();
    $role = Role::query()->create(['name' => 'Free', 'slug' => 'free'])->fresh();

    Livewire::test('authman::admin.roles')->call('delete', $role->delete_token)->assertForbidden();
});
