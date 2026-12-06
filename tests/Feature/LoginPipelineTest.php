<?php

declare(strict_types=1);

use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\CredentialResolver;

function lastFailure(): ?LoginFailureReason
{
    return LoginAttempt::query()->latest('id')->first()?->failure_reason;
}

function loginError(): ?string
{
    return session('errors')?->first('login');
}

it('renders the login form with one login field', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('name="login"', false)
        ->assertSee(__('authman::authman.login_label_username'));
});

it('logs in with the email address', function (): void {
    $user = makeUser();

    postLogin('ada@example.test')->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('logs in with the username', function (): void {
    $user = makeUser(['username' => 'ada']);

    postLogin('ada')->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('ignores usernames when username login is off', function (): void {
    config(['authman.username.enabled' => false]);
    makeUser(['username' => 'ada']);

    postLogin('ada');

    expect(loginError())->toBe(__('auth.failed'));
    $this->assertGuest();
});

it('answers a wrong password and an unknown login the same way, and records both', function (): void {
    makeUser();

    postLogin('ada@example.test', 'wrong');
    $wrongPassword = loginError();
    postLogin('nobody@example.test', 'wrong');
    $unknownLogin = loginError();

    expect($wrongPassword)->toBe(__('auth.failed'))
        ->and($unknownLogin)->toBe($wrongPassword)
        ->and(LoginAttempt::query()->where('failure_reason', LoginFailureReason::InvalidCredentials)->count())->toBe(2)
        ->and(LoginAttempt::query()->whereNull('user_id')->count())->toBe(1);
    $this->assertGuest();
});

it('says an account is inactive only after the right password', function (): void {
    makeUser(['status' => AccountStatus::Inactive]);

    postLogin('ada@example.test', 'wrong');
    expect(loginError())->toBe(__('auth.failed'));

    postLogin('ada@example.test');
    expect(loginError())->toBe(__('authman::authman.inactive'))
        ->and(lastFailure())->toBe(LoginFailureReason::Inactive);
    $this->assertGuest();
});

it('never locks an inactive account for its correct password', function (): void {
    makeUser(['status' => AccountStatus::Inactive]);

    foreach (range(1, 6) as $_) {
        postLogin('ada@example.test');
    }

    expect(loginError())->toBe(__('authman::authman.inactive'));
});

it('locks an account after five wrong passwords, even for the right one, until the lock ends', function (): void {
    $user = makeUser();
    foreach (range(1, 5) as $_) {
        postLogin('ada@example.test', 'wrong');
    }

    postLogin('ada@example.test');

    expect(loginError())->toBe(CredentialResolver::lockoutMessage(15 * 60))
        ->and(lastFailure())->toBe(LoginFailureReason::Locked);
    $this->assertGuest();

    $this->travel(16)->minutes();
    postLogin('ada@example.test')->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('locks an unknown login with the same message as a real account', function (): void {
    foreach (range(1, 6) as $_) {
        postLogin('nobody@example.test', 'wrong');
    }

    expect(loginError())->toBe(CredentialResolver::lockoutMessage(15 * 60));
});

it('refuses every login from a blocked IP', function (): void {
    makeUser();
    BlockedIp::query()->create(['ip_address' => '127.0.0.1', 'blocked_until' => now()->addHour(), 'reason' => 'too_many_failures']);

    postLogin('ada@example.test');

    expect(loginError())->toBe(CredentialResolver::lockoutMessage(60 * 60))
        ->and(lastFailure())->toBe(LoginFailureReason::IpBlocked);
    $this->assertGuest();
});

it('blocks an IP after twenty failures spread over different logins', function (): void {
    foreach (range(1, 20) as $i) {
        postLogin("someone{$i}@example.test", 'wrong');
    }

    expect(BlockedIp::query()->where('ip_address', '127.0.0.1')->exists())->toBeTrue();
});

it('warns on the last tries before a lock, the same for a known and an unknown login', function (): void {
    makeUser();

    foreach (['ada@example.test', 'nobody@example.test'] as $login) {
        foreach ([1, 2] as $try) {
            postLogin($login, 'wrong');
            expect(loginError())->toBe(__('auth.failed'));
        }

        foreach ([2, 1] as $left) {
            postLogin($login, 'wrong');
            expect(loginError())->toBe(__('auth.failed').' '.trans_choice('authman::authman.attempts_left', $left, ['count' => $left]));
        }
    }
});
