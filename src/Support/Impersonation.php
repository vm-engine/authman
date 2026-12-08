<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LogicException;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\ImpersonationStarted;
use VmEngine\Authman\Events\ImpersonationStopped;

/**
 * Signing in as another user. The real user's key stays in the session, and switching never
 * fires Laravel's Login event, so it isn't recorded as the other user's sign-in.
 */
final class Impersonation
{
    public const SESSION_KEY = 'authman.impersonator';

    public function isActive(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public function impersonator(): (Model&AuthmanUser)|null
    {
        $key = session(self::SESSION_KEY);

        return is_int($key) || is_string($key) ? Users::find($key) : null;
    }

    /**
     * Why $actor may not sign in as $target (a translation key), or null when allowed.
     */
    public function refusal(AuthmanUser $actor, AuthmanUser $target): ?string
    {
        return match (true) {
            $this->isActive() => 'authman::authman.impersonate_refused_nested',
            app(UserGuard::class)->same($actor, $target) => 'authman::authman.impersonate_refused_self',
            $target->isSuperAdmin() => 'authman::authman.impersonate_refused_super_admin',
            ! $target->isActive() => 'authman::authman.impersonate_refused_inactive',
            // Stops impersonation being used to climb from one impersonator to another.
            ! $actor->isSuperAdmin() && Gate::forUser($target)->allows('authman.users.impersonate') => 'authman::authman.impersonate_refused_impersonator',
            // Only someone the actor could edit: signing in as a stronger admin would lend their powers.
            default => app(UserGuard::class)->cannotManage($actor, $target),
        };
    }

    public function start(Model&AuthmanUser $actor, Model&AuthmanUser $target): void
    {
        session()->put(self::SESSION_KEY, $actor->getKey());
        $this->switchTo($target);
        ImpersonationStarted::dispatch($actor, $target);
    }

    /**
     * Back to the real user, who is returned; when they no longer exist, the session ends.
     */
    public function stop(): (Model&AuthmanUser)|null
    {
        $impersonator = $this->impersonator();
        $impersonated = $this->guard()->user();

        if ($impersonator === null) {
            $this->endSession();

            return null;
        }

        session()->forget(self::SESSION_KEY);
        $this->switchTo($impersonator);

        if ($impersonated instanceof AuthmanUser) {
            ImpersonationStopped::dispatch($impersonator, $impersonated);
        }

        return $impersonator;
    }

    /**
     * End the whole session, leaving both users' remember tokens alone (Auth::logout() would
     * cycle the impersonated user's, signing them out of their own devices).
     */
    public function endSession(): void
    {
        session()->forget(self::SESSION_KEY);
        $this->guard()->logoutCurrentDevice();
        session()->invalidate();
        session()->regenerateToken();
    }

    /**
     * Point the session at $user without the Login event. The identity-check window is
     * dropped, so a fresh check never carries over from one user to the other.
     */
    private function switchTo(Model&AuthmanUser $user): void
    {
        $guard = $this->guard();
        session()->put($guard->getName(), $user->getAuthIdentifier());

        // AuthenticateSession, when the host uses it, logs out a session whose stored hash
        // doesn't match the current user's password.
        $hashKey = 'password_hash_'.$this->guardName();

        if (session()->has($hashKey)) {
            session()->put($hashKey, $guard->hashPasswordForCookie((string) $user->getAuthPassword()));
        }

        session()->forget('authman.otp_verified_at');
        session()->migrate(true);
        $guard->setUser($user);
    }

    private function guard(): SessionGuard
    {
        $guard = Auth::guard($this->guardName());

        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Impersonation needs a session guard.');
        }

        return $guard;
    }

    private function guardName(): string
    {
        return (string) config('fortify.guard', 'web');
    }
}
