<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Model;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use VmEngine\Authman\Contracts\AuthmanUser;

/**
 * "Prove it's you again": the authenticator app when the user has one, otherwise an email
 * code. Used by the verify-identity screen (2FA refresh and OTP-protected actions).
 */
final class SecondFactor
{
    public function __construct(
        private readonly EmailOtp $emailOtp,
        private readonly TwoFactorAuthenticationProvider $totp,
    ) {}

    /**
     * @return 'app'|'email'
     */
    public function method(AuthmanUser $user): string
    {
        return $user->usesAuthenticatorApp() ? 'app' : 'email';
    }

    public function start(AuthmanUser $user): void
    {
        if ($this->method($user) === 'email') {
            $this->emailOtp->send($user);
        }
    }

    public function verify(AuthmanUser $user, string $code): bool
    {
        if ($this->method($user) === 'email') {
            return $this->emailOtp->verify($user, $code);
        }

        $secret = $user instanceof Model ? $user->getAttribute('two_factor_secret') : null;

        return is_string($secret)
            && $this->totp->verify(Fortify::currentEncrypter()->decrypt($secret), trim($code));
    }

    /**
     * The session() store is the one StartSession puts on web requests, and it is also there
     * for Livewire updates, where $request->session() may not be set.
     */
    public function markPassed(AuthmanUser $user): void
    {
        $user->markTwoFactorPassed();
        session()->put([
            'authman.session_verified' => true,
            'authman.otp_verified_at' => now()->getTimestamp(),
        ]);
    }

    /**
     * Whether identity was verified in this session within the window (otp_protect.remember_minutes).
     */
    public function isFresh(?int $minutes = null): bool
    {
        $verifiedAt = session('authman.otp_verified_at');
        $window = ($minutes ?? (int) config('authman.otp_protect.remember_minutes', 15)) * 60;

        return is_int($verifiedAt) && now()->getTimestamp() - $verifiedAt < $window;
    }
}
