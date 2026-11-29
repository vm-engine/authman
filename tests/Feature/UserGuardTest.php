<?php

declare(strict_types=1);

use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Support\UserGuard;

it('lets only super admins manage super admins', function (): void {
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    $other = makeSuperAdmin(['email' => 'other@example.test']);
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.users.update');

    expect(app(UserGuard::class)->cannotManage($admin, $root))->toBe('authman::authman.user_refused_super_admin')
        ->and(app(UserGuard::class)->cannotManage($other, $root))->toBeNull()
        ->and(app(UserGuard::class)->cannotManage($admin, makeUser(['email' => 'joe@example.test'])))->toBeNull();
});

it('never removes yourself or the last active super admin', function (): void {
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    $sleeper = makeSuperAdmin(['email' => 'sleeper@example.test', 'status' => AccountStatus::Inactive]);
    $joe = makeUser(['email' => 'joe@example.test']);
    $guard = app(UserGuard::class);

    expect($guard->cannotRemove($root, $root))->toBe('authman::authman.user_refused_self')
        ->and($guard->cannotRemove($sleeper, $root))->toBe('authman::authman.user_refused_last_super_admin')
        ->and($guard->cannotRemove($root, $joe))->toBeNull();

    makeSuperAdmin(['email' => 'backup@example.test']);
    expect($guard->cannotRemove($sleeper, $root))->toBeNull();
});

it('needs roles.update to change roles, and a super admin to touch the super admin role', function (): void {
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    $editor = grantAbilities(makeUser(['email' => 'editor@example.test']), 'authman.users.update');
    $roleAdmin = grantAbilities(makeUser(['email' => 'roles@example.test']), 'authman.users.update', 'authman.roles.update');
    $guard = app(UserGuard::class);

    expect($guard->cannotChangeRoles($editor, null, [], []))->toBeNull()
        ->and($guard->cannotChangeRoles($editor, null, [], ['clerk']))->toBe('authman::authman.user_refused_roles')
        ->and($guard->cannotChangeRoles($roleAdmin, null, [], ['clerk']))->toBeNull()
        ->and($guard->cannotChangeRoles($roleAdmin, null, [], ['super-admin']))->toBe('authman::authman.user_refused_super_admin_role')
        ->and($guard->cannotChangeRoles($root, null, [], ['super-admin']))->toBeNull()
        ->and($guard->cannotChangeRoles($root, $root, ['super-admin'], []))->toBe('authman::authman.user_refused_last_super_admin');
});

it('never lets you change your own permissions', function (): void {
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.users.permissions');

    expect(app(UserGuard::class)->cannotEditPermissions($admin, $admin))->toBe('authman::authman.user_refused_self_permissions')
        ->and(app(UserGuard::class)->cannotEditPermissions($admin, makeUser(['email' => 'joe@example.test'])))->toBeNull();
});

it('lets only super admins manage other admins', function (): void {
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.update');
    $otherAdmin = grantAbilities(makeUser(['email' => 'other@example.test']), 'authman.access', 'authman.roles.update');
    $root = makeSuperAdmin(['email' => 'root@example.test']);

    expect(app(UserGuard::class)->cannotManage($admin, $otherAdmin))->toBe('authman::authman.user_refused_admin')
        ->and(app(UserGuard::class)->cannotRemove($admin, $otherAdmin))->toBe('authman::authman.user_refused_admin')
        ->and(app(UserGuard::class)->cannotEditPermissions($admin, $otherAdmin))->toBe('authman::authman.user_refused_admin')
        ->and(app(UserGuard::class)->cannotManage($root, $otherAdmin))->toBeNull()
        ->and(app(UserGuard::class)->cannotManage($admin, makeUser(['email' => 'joe@example.test'])))->toBeNull();
});
