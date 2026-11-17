<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use VmEngine\Authman\Support\Recaptcha;
use VmEngine\Authman\Tests\Fixtures\User;

it('serves every Fortify screen from authman', function (): void {
    $this->get(route('register'))->assertOk()->assertViewIs('authman::auth.register');
    $this->get(route('password.request'))->assertOk()->assertViewIs('authman::auth.forgot-password');
    $this->get(route('password.reset', ['token' => 'abc', 'email' => 'ada@example.test']))->assertOk()->assertViewIs('authman::auth.reset-password');

    $unverified = makeUser(['email_verified_at' => null]);
    $this->actingAs($unverified)->get(route('verification.notice'))->assertOk()->assertViewIs('authman::auth.verify-email');
});

it('serves the confirm-password and two-factor challenge screens', function (): void {
    $user = makeUser();

    $this->actingAs($user)->get(route('password.confirm'))->assertOk()->assertViewIs('authman::auth.confirm-password');

    auth()->logout();
    $this->withSession(['login.id' => $user->id])->get(route('two-factor.login'))->assertOk()->assertViewIs('authman::auth.two-factor-challenge');
});

it('confirms the password of a signed-in user', function (): void {
    $this->actingAs(makeUser());

    $this->post(route('password.confirm.store'), ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

it('uses only its own, ui-kit and layout Blade components in its views', function (): void {
    $stray = [];

    foreach (File::allFiles(dirname(__DIR__, 2).'/resources/views') as $file) {
        preg_match_all('/<x-(?!authman::|ui::|dynamic-component\b|slot\b)([a-z0-9.:-]+)/', $file->getContents(), $matches);

        foreach ($matches[1] as $component) {
            $stray[] = $file->getRelativePathname().': '.$component;
        }
    }

    // An unknown component renders as a raw tag instead of failing, so check the source.
    expect($stray)->toBe([]);
});

it('registers with a username', function (): void {
    $this->post(route('register.store'), [
        'name' => 'Grace Hopper', 'username' => 'grace', 'email' => 'grace@example.test',
        'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
    ])->assertRedirect('/dashboard');

    $user = User::query()->where('email', 'grace@example.test')->first();
    expect($user?->username)->toBe('grace');
    $this->assertAuthenticatedAs($user);
});

it('rejects taken and malformed usernames', function (): void {
    makeUser(['username' => 'grace']);

    foreach (['grace', 'grace@x'] as $username) {
        $this->post(route('register.store'), [
            'name' => 'G', 'username' => $username, 'email' => "{$username}-new@example.test",
            'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasErrors('username');
    }
});

it('ignores the username when username login is off', function (): void {
    config(['authman.username.enabled' => false]);

    $this->post(route('register.store'), [
        'name' => 'Grace', 'username' => 'grace', 'email' => 'grace@example.test',
        'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
    ]);

    expect(User::query()->where('email', 'grace@example.test')->value('username'))->toBeNull();
});

it('checks reCAPTCHA on registration when it is on', function (): void {
    config(['authman.recaptcha.enabled' => true, 'authman.recaptcha.secret_key' => 'k']);
    Http::fake([Recaptcha::VERIFY_URL => Http::response(['success' => false])]);

    $this->post(route('register.store'), [
        'name' => 'Grace', 'email' => 'grace@example.test',
        'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123', 'g-recaptcha-response' => 'x',
    ])->assertSessionHasErrors('recaptcha');

    expect(User::query()->where('email', 'grace@example.test')->exists())->toBeFalse();
});

it('resets a password, clearing a forced change and an account lock', function (): void {
    $user = makeUser();
    $user->forceFill(['must_change_password' => true, 'blocked_until' => now()->addMinutes(10)])->save();
    $token = Password::broker()->createToken($user);

    $this->post(route('password.update'), [
        'token' => $token, 'email' => 'ada@example.test',
        'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1',
    ])->assertRedirect(route('login'));

    $user->refresh();
    expect(Hash::check('Brand-new-pass-1', $user->password))->toBeTrue()
        ->and($user->mustChangePassword())->toBeFalse()
        ->and($user->lockedUntil())->toBeNull();
});
