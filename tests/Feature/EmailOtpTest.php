<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Fortify\RedirectIfEmailOtpRequired;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Notifications\EmailOtpCode;
use VmEngine\Authman\Support\EmailOtp;

beforeEach(fn () => Notification::fake());

it('sends a code that verifies once', function (): void {
    $user = makeUser();
    $otp = app(EmailOtp::class);

    expect($otp->send($user))->toBeTrue();
    $code = sentOtpCode($user);

    expect($code)->toMatch('/^\d{6}$/')
        ->and($otp->verify($user, $code))->toBeTrue()
        ->and($otp->verify($user, $code))->toBeFalse();
});

it('expires codes and burns them after too many wrong tries', function (): void {
    $user = makeUser();
    $otp = app(EmailOtp::class);

    $otp->send($user);
    $this->travel(11)->minutes();
    expect($otp->verify($user, sentOtpCode($user)))->toBeFalse();

    $otp->send($user);
    $code = sentOtpCode($user);
    foreach (range(1, 5) as $_) {
        $otp->verify($user, $code === '000000' ? '111111' : '000000');
    }
    expect($otp->verify($user, $code))->toBeFalse();
});

it('refuses to resend inside the cooldown', function (): void {
    $user = makeUser();
    $otp = app(EmailOtp::class);

    expect($otp->send($user))->toBeTrue()
        ->and($otp->send($user))->toBeFalse();

    $this->travel(61)->seconds();
    expect($otp->send($user))->toBeTrue();
});

it('sends users who enabled email codes to the challenge instead of logging them in', function (): void {
    $user = makeUser(['email_otp_enabled' => true]);

    postLogin('ada@example.test')->assertRedirect(route('authman.otp'));

    $this->assertGuest();
    expect(session(RedirectIfEmailOtpRequired::SESSION_USER))->toBe($user->id);
    Notification::assertSentTo($user, EmailOtpCode::class);
});

it('requires email codes for super admins by default', function (): void {
    $user = makeUser();
    Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
    $user->assignRole('super-admin');

    postLogin('ada@example.test')->assertRedirect(route('authman.otp'));
});

it('asks an authenticator-app user for the app code, not an email code', function (): void {
    $user = makeUser(['email_otp_enabled' => true]);
    $user->forceFill(['two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()), 'two_factor_confirmed_at' => now()])->save();

    postLogin('ada@example.test')->assertRedirect(route('two-factor.login'));

    Notification::assertNothingSent();
});

it('logs straight in when email codes are switched off', function (): void {
    config(['authman.email_otp.enabled' => false]);
    makeUser(['email_otp_enabled' => true]);

    postLogin('ada@example.test')->assertRedirect('/dashboard');
});

it('logs in with the right code on the challenge screen', function (): void {
    $user = makeUser(['email_otp_enabled' => true]);
    postLogin('ada@example.test');

    $this->get(route('authman.otp'))->assertOk();

    Livewire::test('authman::otp-challenge')
        ->set('code', sentOtpCode($user))
        ->call('verify')
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
    $attempt = LoginAttempt::query()->latest('id')->first();
    expect($attempt->channel)->toBe(LoginChannel::EmailOtp)
        ->and($attempt->succeeded)->toBeTrue()
        ->and($user->fresh()->last_2fa_at)->not->toBeNull()
        ->and(session(RedirectIfEmailOtpRequired::SESSION_USER))->toBeNull();
});

it('rejects a wrong code and records it', function (): void {
    makeUser(['email_otp_enabled' => true]);
    postLogin('ada@example.test');

    Livewire::test('authman::otp-challenge')
        ->set('code', '999999')
        ->call('verify')
        ->assertHasErrors('code');

    $this->assertGuest();
    expect(LoginAttempt::query()->latest('id')->first()->failure_reason)->toBe(LoginFailureReason::EmailOtpFailed);
});

it('sends people without a pending challenge back to the login screen', function (): void {
    Livewire::test('authman::otp-challenge')->assertRedirect(route('login'));
});

it('tells the user to wait when resending inside the cooldown', function (): void {
    makeUser(['email_otp_enabled' => true]);
    postLogin('ada@example.test');

    Livewire::test('authman::otp-challenge')->call('resend')->assertHasErrors('code');
});

it('shows the address the code went to, with its name hidden', function (): void {
    $user = makeUser(['email' => 'ada@example.test', 'email_otp_enabled' => true]);

    postLogin('ada@example.test')->assertRedirect(route('authman.otp'));

    $this->get(route('authman.otp'))->assertOk()->assertSee('a***@example.test')->assertDontSee('ada@example.test');
});
