<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\EmailChanged;
use VmEngine\Authman\Notifications\EmailChangeVerification;

/**
 * A new email address only replaces the old one after its owner opens a signed link sent to
 * it. The link carries a hash of the pending address, so a later change voids older links.
 */
final class EmailChange
{
    public function request(Model&AuthmanUser $user, string $newEmail): void
    {
        $user->forceFill(['pending_email' => $newEmail])->save();

        $url = URL::temporarySignedRoute(
            'authman.email-change.verify',
            now()->addMinutes(max(1, (int) config('authman.email_change.expiry_minutes', 60))),
            ['id' => $user->getKey(), 'hash' => sha1($newEmail)],
        );

        Notification::route('mail', $newEmail)->notify(new EmailChangeVerification($url));
    }

    public function cancel(Model&AuthmanUser $user): void
    {
        $user->forceFill(['pending_email' => null])->save();
    }

    public function confirm(Model&AuthmanUser $user, string $hash): bool
    {
        $pending = $user->getAttribute('pending_email');

        if (! is_string($pending) || ! hash_equals(sha1($pending), $hash)) {
            return false;
        }

        if ($user->newQuery()->where('email', $pending)->whereKeyNot($user->getKey())->exists()) {
            return false;
        }

        $oldEmail = (string) $user->getAttribute('email');
        $user->forceFill(['email' => $pending, 'pending_email' => null, 'email_verified_at' => now()])->save();
        EmailChanged::dispatch($user, $oldEmail, $pending);

        return true;
    }
}
