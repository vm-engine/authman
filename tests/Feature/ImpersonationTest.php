<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Events\ImpersonationStarted;
use VmEngine\Authman\Events\ImpersonationStopped;
use VmEngine\Authman\Support\Impersonation;
use VmEngine\Authman\Tests\Fixtures\User;

function impersonator(): User
{
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test', 'name' => 'Admin']), 'authman.access', 'authman.users.read', 'authman.users.impersonate');
    test()->actingAs($admin);

    return $admin;
}

it('refuses yourself, super admins, inactive users and fellow impersonators', function (): void {
    $admin = impersonator();
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    $sleeper = makeUser(['email' => 'sleeper@example.test', 'status' => AccountStatus::Inactive]);
    $peer = grantAbilities(makeUser(['email' => 'peer@example.test']), 'authman.users.impersonate');
    $joe = makeUser(['email' => 'joe@example.test']);
    $refusal = fn (User $actor, User $target): ?string => app(Impersonation::class)->refusal($actor, $target);

    expect($refusal($admin, $admin))->toBe('authman::authman.impersonate_refused_self')
        ->and($refusal($admin, $root))->toBe('authman::authman.impersonate_refused_super_admin')
        ->and($refusal($admin, $sleeper))->toBe('authman::authman.impersonate_refused_inactive')
        ->and($refusal($admin, $peer))->toBe('authman::authman.impersonate_refused_impersonator')
        ->and($refusal($root, $peer))->toBeNull()
        ->and($refusal($admin, $joe))->toBeNull();
});

it('signs in as the user without a login event, and back again', function (): void {
    Event::fake([Login::class, ImpersonationStarted::class, ImpersonationStopped::class]);
    $admin = impersonator();
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);
    session(['authman.otp_verified_at' => now()->getTimestamp()]);

    Livewire::test('authman::admin.users')->call('impersonate', $joe->delete_token)->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($joe);
    expect(session('authman.impersonator'))->toBe($admin->id)
        ->and(session('authman.otp_verified_at'))->toBeNull()
        ->and(Blade::render('<x-authman::impersonation-banner />'))->toContain('Joe');
    Event::assertNotDispatched(Login::class);
    Event::assertDispatched(ImpersonationStarted::class);

    $this->post(route('authman.impersonation.stop'))->assertRedirect(route('authman.admin.users.index'));

    $this->assertAuthenticatedAs($admin);
    expect(session()->has('authman.impersonator'))->toBeFalse()
        ->and(Blade::render('<x-authman::impersonation-banner />'))->not->toContain('Joe');
    Event::assertDispatched(ImpersonationStopped::class);
});

it('closes credential and admin pages, but never traps the admin on a password change', function (): void {
    $this->actingAs(makeSuperAdmin(['email' => 'root@example.test'])); // only a super admin may sign in as another admin
    $joe = grantAbilities(makeUser(['email' => 'joe@example.test', 'must_change_password' => true]), 'authman.access', 'authman.users.read');
    Livewire::test('authman::admin.users')->call('impersonate', $joe->delete_token);

    $this->get(route('profile.edit'))->assertForbidden();
    $this->get(route('authman.admin.users.index'))->assertForbidden();
    $this->get('/dashboard')->assertOk();
});

it('ends the whole session on logout, leaving the user\'s remember token alone', function (): void {
    impersonator();
    $joe = makeUser(['email' => 'joe@example.test', 'remember_token' => 'joes-token']);
    Livewire::test('authman::admin.users')->call('impersonate', $joe->delete_token);

    $this->post(route('logout'))->assertRedirect('/');

    $this->assertGuest();
    expect($joe->fresh()->remember_token)->toBe('joes-token');
});

it('needs authman.users.impersonate', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.read'));
    $joe = makeUser(['email' => 'joe@example.test']);

    Livewire::test('authman::admin.users')->call('impersonate', $joe->delete_token)->assertForbidden();
});
