<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\IpBlocked;
use VmEngine\Authman\Events\UserLocked;
use VmEngine\Authman\Models\BlockedIp;

/**
 * Account lockout and IP blocking. Failures are counted with the rate limiter; an account
 * lock lives in users.blocked_until and an IP block in blocked_ips, so both survive a cache
 * flush and can be listed and cleared.
 *
 * ponytail: the counting window starts at the first failure (rate-limiter decay), not a
 * sliding window; count login_attempts rows instead if that ever matters.
 */
final class Lockout
{
    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * Seconds until this login may be tried again, or null when it isn't locked. Unknown
     * logins lock exactly like real ones, so a lockout reveals nothing about the account.
     */
    public function secondsUntilLoginAllowed(?AuthmanUser $user, string $login): ?int
    {
        if ($user !== null) {
            $until = $user->lockedUntil();

            return $until === null ? null : max(1, (int) ceil(now()->diffInSeconds($until, true)));
        }

        $key = $this->loginKey($login);

        return $this->limiter->tooManyAttempts($key, $this->maxAttempts())
            ? max(1, $this->limiter->availableIn($key))
            : null;
    }

    public function recordFailedLogin(?AuthmanUser $user, string $login): void
    {
        $decaySeconds = $this->minutes() * 60;

        if ($user === null) {
            $this->limiter->hit($this->loginKey($login), $decaySeconds);

            return;
        }

        $key = $this->userKey($user);

        if ($this->limiter->hit($key, $decaySeconds) >= $this->maxAttempts()) {
            $this->limiter->clear($key);
            $user->lockUntil(now()->addMinutes($this->minutes()));
            UserLocked::dispatch($user);
        }
    }

    /**
     * Failed tries left before the lock, once at most two are left; null before that. Known and
     * unknown logins count alike, so the warning reveals nothing about the account.
     */
    public function warningAttemptsLeft(?AuthmanUser $user, string $login): ?int
    {
        $used = (int) $this->limiter->attempts($user === null ? $this->loginKey($login) : $this->userKey($user));
        $left = $this->maxAttempts() - $used;

        return $used > 0 && $left > 0 && $left <= 2 ? $left : null;
    }

    /**
     * Forget the failures and any lock, after a successful login or an unlock.
     */
    public function clearLogin(AuthmanUser $user, string $login = ''): void
    {
        $this->limiter->clear($this->userKey($user));

        if ($login !== '') {
            $this->limiter->clear($this->loginKey($login));
        }

        if ($user->lockedUntil() !== null) {
            $user->lockUntil(null);
        }
    }

    /**
     * Lift an account lock and forget the failures counted against its email and username.
     */
    public function unlockAccount(AuthmanUser $user): void
    {
        $logins = $user instanceof Model ? array_filter([$user->getAttribute('email'), $user->getAttribute('username')]) : [];

        foreach ($logins as $login) {
            $this->clearLogin($user, (string) $login);
        }

        $this->clearLogin($user);
    }

    public function secondsUntilIpAllowed(string $ip): ?int
    {
        $until = BlockedIp::activeUntil($ip);

        return $until === null ? null : max(1, (int) ceil(now()->diffInSeconds($until, true)));
    }

    public function recordIpFailure(string $ip): void
    {
        if ($ip === '') {
            return;
        }

        $key = $this->ipKey($ip);

        if ($this->limiter->hit($key, $this->ipMinutes() * 60) < $this->ipMaxAttempts()) {
            return;
        }

        $this->limiter->clear($key);
        $until = now()->addMinutes($this->ipMinutes());
        BlockedIp::query()->updateOrCreate(['ip_address' => $ip], ['blocked_until' => $until, 'reason' => 'too_many_failures']);
        IpBlocked::dispatch($ip, $until);
    }

    public function unblockIp(string $ip): bool
    {
        $this->limiter->clear($this->ipKey($ip));

        return BlockedIp::query()->where('ip_address', $ip)->delete() > 0;
    }

    private function userKey(AuthmanUser $user): string
    {
        return 'authman:user:'.$user->getAuthIdentifier();
    }

    private function loginKey(string $login): string
    {
        return 'authman:login:'.sha1(Str::lower(trim($login)));
    }

    private function ipKey(string $ip): string
    {
        return 'authman:ip:'.$ip;
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('authman.lockout.max_attempts', 5));
    }

    private function minutes(): int
    {
        return max(1, (int) config('authman.lockout.minutes', 15));
    }

    private function ipMaxAttempts(): int
    {
        return max(1, (int) config('authman.lockout.ip_max_attempts', 20));
    }

    private function ipMinutes(): int
    {
        return max(1, (int) config('authman.lockout.ip_minutes', 60));
    }
}
