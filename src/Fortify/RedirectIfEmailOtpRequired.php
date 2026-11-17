<?php

declare(strict_types=1);

namespace VmEngine\Authman\Fortify;

use Closure;
use Illuminate\Http\Request;
use Laravel\Fortify\Features;
use VmEngine\Authman\Support\CredentialResolver;
use VmEngine\Authman\Support\EmailOtp;

/**
 * Login pipeline step after Fortify's 2FA redirect: users who need an email code get one and
 * are parked in the session (not logged in) until the challenge screen accepts it.
 */
final class RedirectIfEmailOtpRequired
{
    public const SESSION_USER = 'authman.otp.id';

    public const SESSION_REMEMBER = 'authman.otp.remember';

    public function __construct(
        private readonly CredentialResolver $resolver,
        private readonly EmailOtp $otp,
    ) {}

    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $user = ($this->resolver)($request);
        $appWins = $user->usesAuthenticatorApp() && Features::enabled(Features::twoFactorAuthentication());

        if ($appWins || ! $user->requiresEmailOtp()) {
            return $next($request);
        }

        $this->otp->send($user);
        $request->session()->put([
            self::SESSION_USER => $user->getAuthIdentifier(),
            self::SESSION_REMEMBER => $request->boolean('remember'),
        ]);

        return $request->wantsJson()
            ? response()->json(['email_otp' => true])
            : redirect()->route('authman.otp');
    }
}
