<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Events\PasswordChanged;

it('creates the authman tables and user columns', function (): void {
    expect(Schema::hasTable('login_attempts'))->toBeTrue()
        ->and(Schema::hasTable('blocked_ips'))->toBeTrue()
        ->and(Schema::hasColumns('users', [
            'username', 'status', 'blocked_until', 'must_change_password', 'password_changed_at',
            'password_expiry_days', 'email_otp_enabled', 'last_login_at', 'last_2fa_at', 'pending_email', 'avatar_path',
        ]))->toBeTrue();
});

it('starts active, unlocked and without a forced password change', function (): void {
    $user = makeUser();

    expect($user->status)->toBe(AccountStatus::Active)
        ->and($user->isActive())->toBeTrue()
        ->and($user->lockedUntil())->toBeNull()
        ->and($user->mustChangePassword())->toBeFalse();
});

it('stamps password_changed_at, clears a forced change and fires PasswordChanged on a new password', function (): void {
    Event::fake([PasswordChanged::class]);
    $user = makeUser();
    $user->forceFill(['must_change_password' => true])->save();

    $user->changePassword('a-brand-new-password');

    $user->refresh();
    expect($user->mustChangePassword())->toBeFalse()
        ->and($user->password_changed_at->isToday())->toBeTrue();
    Event::assertDispatched(PasswordChanged::class, fn (PasswordChanged $event): bool => $event->user->is($user));
});

it('keeps a forced change when it is set together with a temporary password', function (): void {
    $user = makeUser();

    $user->forceFill(['password' => 'temporary-pass', 'must_change_password' => true])->save();

    expect($user->fresh()->mustChangePassword())->toBeTrue();
});

it('expires passwords globally and per user', function (): void {
    $user = makeUser();
    $user->forceFill(['password_changed_at' => now()->subDays(100)])->saveQuietly();

    expect($user->fresh()->passwordHasExpired())->toBeFalse();

    config(['authman.password.expiry_days' => 90]);
    expect($user->fresh()->passwordHasExpired())->toBeTrue();

    $user->forceFill(['password_expiry_days' => 365])->saveQuietly();
    expect($user->fresh()->passwordHasExpired())->toBeFalse();
});

it('requires email OTP when enabled for the user or held by a required role', function (): void {
    $user = makeUser();
    expect($user->requiresEmailOtp())->toBeFalse();

    $user->forceFill(['email_otp_enabled' => true])->save();
    expect($user->fresh()->requiresEmailOtp())->toBeTrue();

    $admin = makeUser(['email' => 'root@example.test']);
    Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
    $admin->assignRole('super-admin');
    expect($admin->fresh()->requiresEmailOtp())->toBeTrue();

    config(['authman.email_otp.enabled' => false]);
    expect($admin->fresh()->requiresEmailOtp())->toBeFalse();
});

it('labels the authenticator-app QR code with the email address', function (): void {
    $user = makeUser();
    $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')])->save();

    expect(urldecode($user->fresh()->twoFactorQrCodeUrl()))->toContain('ada@example.test');
});

it('reports a lock only while it lasts', function (): void {
    $user = makeUser();

    $user->lockUntil(now()->addMinutes(15));
    expect($user->fresh()->lockedUntil())->not->toBeNull();

    $this->travel(16)->minutes();
    expect($user->fresh()->lockedUntil())->toBeNull();
});
