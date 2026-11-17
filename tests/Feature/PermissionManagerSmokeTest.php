<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

it('migrates the permission manager tables on Laravel 13', function (): void {
    expect(Schema::hasTable('roles'))->toBeTrue()
        ->and(Schema::hasTable('permissions'))->toBeTrue()
        ->and(Schema::hasTable('user_roles'))->toBeTrue()
        ->and(Schema::hasTable('user_permissions'))->toBeTrue();
});

it('assigns a role by slug and answers hasRole and isSuperAdmin', function (): void {
    Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
    $user = makeUser();

    $user->assignRole('super-admin');

    expect($user->fresh()->hasRole('super-admin'))->toBeTrue()
        ->and($user->fresh()->isSuperAdmin())->toBeTrue();
});

it('lets a super admin pass any gate', function (): void {
    Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
    $user = makeUser();
    $user->assignRole('super-admin');

    expect(Gate::forUser($user->fresh())->allows('anything.at-all'))->toBeTrue();
});

it('denies an ability nobody granted', function (): void {
    expect(Gate::forUser(makeUser())->allows('anything.at-all'))->toBeFalse();
});

it('registers the Fortify login, two-factor and passkey routes', function (): void {
    expect(Route::has('login.store'))->toBeTrue()
        ->and(Route::has('two-factor.login.store'))->toBeTrue()
        ->and(Route::has('passkey.login'))->toBeTrue();
});
