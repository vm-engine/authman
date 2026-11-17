<?php

declare(strict_types=1);

use PragmaRX\Google2FA\Google2FA;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Tests\Fixtures\User;

function withAuthenticatorApp(User $user): string
{
    $secret = (new Google2FA)->generateSecretKey();
    $user->forceFill([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one', 'recovery-two'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $secret;
}

it('records a successful web login, stamps last_login_at and marks the session verified', function (): void {
    $user = makeUser();

    postLogin('ada@example.test')->assertRedirect('/dashboard');

    $attempt = LoginAttempt::query()->latest('id')->first();
    expect($attempt->succeeded)->toBeTrue()
        ->and($attempt->channel)->toBe(LoginChannel::Web)
        ->and($user->fresh()->last_login_at)->not->toBeNull()
        ->and(session('authman.session_verified'))->toBeTrue();
});

it('resets the failure count after a successful login', function (): void {
    $user = makeUser();
    foreach (range(1, 4) as $_) {
        postLogin('ada@example.test', 'wrong');
    }
    postLogin('ada@example.test')->assertRedirect('/dashboard');
    $this->post(route('logout'));

    foreach (range(1, 4) as $_) {
        postLogin('ada@example.test', 'wrong');
    }

    expect($user->fresh()->lockedUntil())->toBeNull();
});

it('records a failed and then a successful authenticator-app challenge', function (): void {
    $user = makeUser();
    $secret = withAuthenticatorApp($user);

    postLogin('ada@example.test')->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['code' => '000000']);

    expect(LoginAttempt::query()->latest('id')->first()->failure_reason)->toBe(LoginFailureReason::TwoFactorFailed);

    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/dashboard');

    $attempt = LoginAttempt::query()->latest('id')->first();
    expect($attempt->channel)->toBe(LoginChannel::TwoFactor)
        ->and($attempt->succeeded)->toBeTrue()
        ->and($user->fresh()->last_2fa_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});
