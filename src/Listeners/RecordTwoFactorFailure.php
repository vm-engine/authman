<?php

declare(strict_types=1);

namespace VmEngine\Authman\Listeners;

use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\Lockout;

/**
 * A wrong authenticator-app or recovery code: record it and count it toward the IP block.
 */
final class RecordTwoFactorFailure
{
    public function __construct(
        private readonly AttemptRecorder $recorder,
        private readonly Lockout $lockout,
    ) {}

    public function handle(TwoFactorAuthenticationFailed $event): void
    {
        $request = request();
        $user = $event->user instanceof AuthmanUser ? $event->user : null;

        $this->recorder->failure($request, LoginChannel::TwoFactor, LoginFailureReason::TwoFactorFailed, $user);
        $this->lockout->recordIpFailure((string) $request->ip());
    }
}
