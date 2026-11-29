<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use LogicException;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Models\Invitation;
use VmEngine\Authman\Notifications\InvitationMail;

/**
 * Invitation links: single use, expiring, only a hash stored. A new link voids the old one.
 */
final class Invitations
{
    public function send(Model&AuthmanUser $user): void
    {
        $token = Str::random(64);
        $hours = max(1, (int) config('authman.invitations.expiry_hours', 48));

        DB::transaction(function () use ($user, $token, $hours): void {
            Invitation::query()->where('user_id', $user->getKey())->whereNull('accepted_at')->delete();
            Invitation::query()->create([
                'user_id' => $user->getKey(),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours($hours),
            ]);
        });

        Notification::send($user, new InvitationMail(route('authman.invitation', ['token' => $token]), $hours));
    }

    /**
     * The invitation behind a link that still works (pending, active user), or null.
     */
    public function find(string $token): ?Invitation
    {
        $invitation = Invitation::query()->pending()->where('token_hash', hash('sha256', $token))->first();
        $user = $invitation?->user;

        return $user instanceof AuthmanUser && $user->isActive() ? $invitation : null;
    }

    /**
     * Set the invited user's password. Returns null when the link was used meanwhile (two
     * submissions racing): only the one that claims the invitation sets a password.
     */
    public function accept(Invitation $invitation, string $password): (Model&AuthmanUser)|null
    {
        $user = $invitation->user;

        if (! $user instanceof AuthmanUser) {
            throw new LogicException('The invited user no longer exists.');
        }

        return DB::transaction(function () use ($invitation, $user, $password): (Model&AuthmanUser)|null {
            $claimed = Invitation::query()
                ->whereKey($invitation->getKey())
                ->whereNull('accepted_at')
                ->update(['accepted_at' => now()]);

            if ($claimed === 0) {
                return null;
            }

            $user->forceFill([
                'password' => Hash::make($password),
                'must_change_password' => false,
                // The link arrived by email, which proves the address.
                'email_verified_at' => $user->getAttribute('email_verified_at') ?? now(),
            ])->save();

            return $user;
        });
    }
}
