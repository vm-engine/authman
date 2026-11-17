<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Events\PasswordChanged;

it('logs out an account deactivated mid-session', function (): void {
    $this->actingAs(makeUser(['status' => AccountStatus::Inactive]))
        ->get('/dashboard')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login' => __('authman::authman.inactive')]);

    $this->assertGuest();
});

it('answers JSON requests from an inactive account with 403', function (): void {
    $this->actingAs(makeUser(['status' => AccountStatus::Inactive]))->getJson('/dashboard')->assertForbidden();
});

it('lets active accounts through', function (): void {
    $this->actingAs(makeUser())->get('/dashboard')->assertOk();
});

it('sends a forced password change to the change screen and keeps it reachable', function (): void {
    $user = makeUser(['must_change_password' => true]);

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('authman.password.change'));
    $this->get(route('authman.password.change'))->assertOk();
    $this->post(route('logout'))->assertRedirect();
});

it('sends an expired password to the change screen', function (): void {
    config(['authman.password.expiry_days' => 90]);
    $user = makeUser();
    // saveQuietly: the saving hook would stamp password_changed_at = now() on a password save.
    $user->forceFill(['password_changed_at' => now()->subDays(91)])->saveQuietly();

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('authman.password.change'));
    $this->getJson('/dashboard')->assertForbidden();
});

it('changes the password and returns to the page the user wanted', function (): void {
    Event::fake([PasswordChanged::class]);
    $user = makeUser(['must_change_password' => true]);
    $this->actingAs($user)->get('/dashboard');

    Livewire::test('authman::password-change')
        ->assertSet('reason', 'forced')
        ->set('password', 'A-much-better-pass-1')
        ->set('password_confirmation', 'A-much-better-pass-1')
        ->call('save')
        ->assertRedirect('/dashboard');

    expect($user->fresh()->mustChangePassword())->toBeFalse();
    Event::assertDispatched(PasswordChanged::class);
    $this->get('/dashboard')->assertOk();
});

it('refuses the current password as the new one', function (): void {
    $this->actingAs(makeUser(['must_change_password' => true]));

    Livewire::test('authman::password-change')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('save')
        ->assertHasErrors('password');
});

it('sends users with nothing to change away from the change screen', function (): void {
    $this->actingAs(makeUser());

    Livewire::test('authman::password-change')->assertRedirect('/dashboard');
});
