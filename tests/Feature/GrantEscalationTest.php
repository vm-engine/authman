<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\Impersonation;
use VmEngine\Authman\Support\Recaptcha;
use VmEngine\Authman\Support\RolePermissions;
use VmEngine\Authman\Support\UserGuard;

/*
 * Nobody but a super admin may hand out an ability they don't hold themselves, whether through
 * a role's matrix, a role's parent, a role given to a user or a per-user override.
 */

beforeEach(function (): void {
    Notification::fake();
    config(['authman.permissions' => ['Shop' => ['shop.read', 'shop.update', 'shop.delete']]]);
    $this->artisan('authman:sync-permissions');
});

it('refuses abilities the actor lacks, unless they are a super admin', function (): void {
    $clerk = grantAbilities(makeUser(['email' => 'clerk@example.test']), 'shop.read');
    $guard = app(UserGuard::class);

    expect($guard->cannotGrant($clerk, ['shop.read']))->toBeNull()
        ->and($guard->cannotGrant($clerk, ['shop.read', 'shop.delete']))->toBe('authman::authman.refused_grant_unheld')
        ->and($guard->cannotGrant(makeSuperAdmin(['email' => 'root@example.test']), ['shop.delete']))->toBeNull();
});

it('keeps a role editor from adding abilities they lack, but lets them keep or remove them', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'roles@example.test']), 'authman.access', 'authman.roles.read', 'authman.roles.update', 'shop.read'));
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);
    $role->assignPermission(['shop.update']);

    Livewire::test('authman::admin.role-form', ['role' => $role])
        ->set('permissions', ['shop.update', 'shop.delete'])
        ->call('save')
        ->assertHasErrors('permissions');

    expect(app(RolePermissions::class)->granted($role->fresh()))->toBe(['shop.update']);

    Livewire::test('authman::admin.role-form', ['role' => $role])
        ->set('permissions', ['shop.update', 'shop.read'])
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('authman::admin.role-form', ['role' => $role])
        ->set('permissions', ['shop.read'])
        ->call('save')
        ->assertHasNoErrors();

    expect(app(RolePermissions::class)->granted($role->fresh()))->toBe(['shop.read']);
});

it('keeps a role editor from inheriting from a stronger role', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'roles@example.test']), 'authman.access', 'authman.roles.read', 'authman.roles.update', 'shop.read'));
    Role::query()->create(['name' => 'Manager', 'slug' => 'manager'])->assignPermission(['shop.delete']);
    $role = Role::query()->create(['name' => 'Clerk', 'slug' => 'clerk']);

    Livewire::test('authman::admin.role-form', ['role' => $role])
        ->set('parent', 'manager')
        ->call('save')
        ->assertHasErrors('parent');

    expect($role->fresh()->inherits()->exists())->toBeFalse();
});

it('keeps a user editor from giving roles that carry abilities they lack', function (): void {
    Role::query()->create(['name' => 'Manager', 'slug' => 'manager'])->assignPermission(['shop.delete']);
    Role::query()->create(['name' => 'Reader', 'slug' => 'reader'])->assignPermission(['shop.read']);
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.create', 'authman.roles.update', 'shop.read'));

    Livewire::test('authman::admin.user-form')
        ->set('name', 'X')->set('email', 'x@example.test')->set('roles', ['manager'])
        ->call('save')
        ->assertHasErrors('roles');

    Livewire::test('authman::admin.user-form')
        ->set('name', 'Y')->set('email', 'y@example.test')->set('roles', ['reader'])
        ->call('save')
        ->assertHasNoErrors();
});

it('keeps a permissions editor from allowing abilities they lack, but lets them deny', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.permissions', 'shop.read'));
    $joe = makeUser(['email' => 'joe@example.test']);

    Livewire::test('authman::admin.user-permissions', ['user' => (string) $joe->id])
        ->set('overrides', [['ability' => 'shop.delete', 'effect' => 'allow', 'expires_at' => '']])
        ->call('save')
        ->assertHasErrors('overrides');

    expect(Gate::forUser($joe->fresh())->allows('shop.delete'))->toBeFalse();

    Livewire::test('authman::admin.user-permissions', ['user' => (string) $joe->id])
        ->set('overrides', [['ability' => 'shop.delete', 'effect' => 'deny', 'expires_at' => ''], ['ability' => 'shop.read', 'effect' => 'allow', 'expires_at' => '']])
        ->call('save')
        ->assertHasNoErrors();

    expect(Gate::forUser($joe->fresh())->allows('shop.read'))->toBeTrue();
});

it('refuses to impersonate someone the actor may not manage', function (): void {
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.impersonate');
    $peer = grantAbilities(makeUser(['email' => 'peer@example.test']), 'authman.access', 'authman.roles.update');

    expect(app(Impersonation::class)->refusal($admin, $peer))->toBe('authman::authman.user_refused_admin')
        ->and(app(Impersonation::class)->refusal(makeSuperAdmin(['email' => 'root@example.test']), $peer))->toBeNull();
});

it('checks reCAPTCHA before telling a registration the email is taken', function (): void {
    makeUser(['email' => 'taken@example.test']);
    config(['authman.recaptcha.enabled' => true, 'authman.recaptcha.site_key' => 'site-key', 'authman.recaptcha.secret_key' => 'secret-key']);
    Http::fake([Recaptcha::VERIFY_URL => Http::response(['success' => false])]);

    $this->post(route('register.store'), [
        'name' => 'Bot', 'email' => 'taken@example.test',
        'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
    ])->assertSessionHasErrors('recaptcha')->assertSessionDoesntHaveErrors('email');
});

it('refuses email codes from a blocked IP', function (): void {
    $user = makeUser(['email_otp_enabled' => true]);
    postLogin('ada@example.test');
    BlockedIp::query()->create(['ip_address' => '127.0.0.1', 'blocked_until' => now()->addHour(), 'reason' => 'too_many_failures']);

    Livewire::test('authman::otp-challenge')
        ->set('code', sentOtpCode($user))
        ->call('verify')
        ->assertHasErrors('code');

    $this->assertGuest();
});
