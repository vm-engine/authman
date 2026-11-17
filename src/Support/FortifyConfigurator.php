<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Fortify\CreateNewUser;
use VmEngine\Authman\Fortify\EnsureIpIsNotBlocked;
use VmEngine\Authman\Fortify\RedirectIfEmailOtpRequired;
use VmEngine\Authman\Fortify\ResetUserPassword;
use VmEngine\Authman\Fortify\VerifyRecaptcha;

/**
 * Points Fortify at authman's views, actions and login pipeline. Runs in app->booted(),
 * after every provider (the host's FortifyServiceProvider included), so authman's setup wins.
 */
final class FortifyConfigurator
{
    public static function configure(): void
    {
        Fortify::loginView(fn (): View => view('authman::auth.login'));
        Fortify::registerView(fn (): View => view('authman::auth.register'));
        Fortify::requestPasswordResetLinkView(fn (): View => view('authman::auth.forgot-password'));
        Fortify::resetPasswordView(fn (): View => view('authman::auth.reset-password'));
        Fortify::verifyEmailView(fn (): View => view('authman::auth.verify-email'));
        Fortify::confirmPasswordView(fn (): View => view('authman::auth.confirm-password'));
        Fortify::twoFactorChallengeView(fn (): View => view('authman::auth.two-factor-challenge'));
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::authenticateUsing(fn (Request $request): AuthmanUser => app(CredentialResolver::class)($request));
        // Fortify's default re-validates ['login' => $user->login, ...]; "login" is a form field, not a column.
        Fortify::confirmPasswordsUsing(
            fn (Authenticatable $user, ?string $password): bool => is_string($password) && Hash::check($password, $user->getAuthPassword()),
        );
        Fortify::authenticateThrough(fn (Request $request): array => self::pipeline());

        self::defineMissingLimiters();
    }

    /**
     * @return list<class-string>
     */
    public static function pipeline(): array
    {
        return array_values(array_filter([
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            EnsureIpIsNotBlocked::class,
            VerifyRecaptcha::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            Features::enabled(Features::twoFactorAuthentication()) ? RedirectsIfTwoFactorAuthenticatable::class : null,
            RedirectIfEmailOtpRequired::class,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]));
    }

    /**
     * The starter kit defines these limiters in the host's FortifyServiceProvider; a host
     * without them would fail on Fortify's throttle middleware, so authman fills the gaps.
     */
    private static function defineMissingLimiters(): void
    {
        $limiters = [
            'login' => fn (Request $request): Limit => Limit::perMinute(5)
                ->by(Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip())),
            'two-factor' => fn (Request $request): Limit => Limit::perMinute(5)
                ->by((string) $request->session()->get('login.id')),
            'passkeys' => fn (Request $request): Limit => Limit::perMinute(10)
                ->by($request->session()->getId().'|'.$request->ip()),
        ];

        foreach ($limiters as $name => $callback) {
            if (RateLimiter::limiter($name) === null) {
                RateLimiter::for($name, $callback);
            }
        }
    }
}
