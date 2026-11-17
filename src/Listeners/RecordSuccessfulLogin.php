<?php

declare(strict_types=1);

namespace VmEngine\Authman\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\Lockout;

/**
 * Every login (password, 2FA challenge, email OTP, passkey, registration, remember-me cookie)
 * fires Laravel's Login event: record it, clear the lockout counters and, unless the session
 * came from a remember-me cookie, mark the session verified for RequireTwoFactorRefresh.
 */
final class RecordSuccessfulLogin
{
    /** Request attribute a screen sets before it logs a user in, to name the channel. */
    public const CHANNEL_ATTRIBUTE = 'authman.channel';

    public function __construct(
        private readonly AttemptRecorder $recorder,
        private readonly Lockout $lockout,
    ) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof AuthmanUser) {
            return;
        }

        $request = request();
        $channel = $this->channel($request);

        $this->recorder->success($request, $channel, $user);
        $this->lockout->clearLogin($user, (string) $request->input(Fortify::username(), ''));
        $user->recordLogin();

        if ($channel->provesSecondFactor()) {
            $user->markTwoFactorPassed();
        }

        // session(), not $request->session(): logins from Livewire updates (email OTP) may not
        // have the store on the request object.
        if ($channel !== LoginChannel::Remember) {
            session()->put('authman.session_verified', true);
        }
    }

    private function channel(Request $request): LoginChannel
    {
        $flagged = $request->attributes->get(self::CHANNEL_ATTRIBUTE);

        if ($flagged instanceof LoginChannel) {
            return $flagged;
        }

        return match (true) {
            $request->routeIs('two-factor.login.store') => LoginChannel::TwoFactor,
            $request->routeIs('passkey.login') => LoginChannel::Passkey,
            $request->routeIs('login.store', 'register.store') => LoginChannel::Web,
            default => LoginChannel::Remember,
        };
    }
}
