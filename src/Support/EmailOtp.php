<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Notifications\EmailOtpCode;

/**
 * Six-digit codes sent by email. Only an HMAC of the code is cached; a code works once,
 * expires after email_otp.expiry_minutes and is burnt after email_otp.max_attempts misses.
 */
final class EmailOtp
{
    /**
     * Send a fresh code. False (nothing sent) inside the resend cooldown; the code
     * already sent stays valid.
     */
    public function send(AuthmanUser $user): bool
    {
        $key = $this->key($user);

        if (Cache::has($key.':cooldown')) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = max(1, (int) config('authman.email_otp.expiry_minutes', 10));
        $expiresAt = now()->addMinutes($minutes);

        Cache::put($key, ['hash' => $this->hash($code), 'attempts' => 0, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);
        Cache::put($key.':cooldown', true, now()->addSeconds(max(1, (int) config('authman.email_otp.resend_seconds', 60))));

        Notification::send($user, new EmailOtpCode($code, $minutes));

        return true;
    }

    public function verify(AuthmanUser $user, string $code): bool
    {
        $key = $this->key($user);

        /** @var array{hash: string, attempts: int, expires_at: int}|null $entry */
        $entry = Cache::get($key);

        if (! is_array($entry) || $entry['expires_at'] <= now()->getTimestamp()) {
            return false;
        }

        if (hash_equals($entry['hash'], $this->hash(trim($code)))) {
            Cache::forget($key);

            return true;
        }

        $entry['attempts']++;

        if ($entry['attempts'] >= max(1, (int) config('authman.email_otp.max_attempts', 5))) {
            Cache::forget($key);
        } else {
            Cache::put($key, $entry, Carbon::createFromTimestamp($entry['expires_at']));
        }

        return false;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function key(AuthmanUser $user): string
    {
        return 'authman:email-otp:'.$user->getAuthIdentifier();
    }
}
