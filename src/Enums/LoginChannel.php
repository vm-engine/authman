<?php

declare(strict_types=1);

namespace VmEngine\Authman\Enums;

enum LoginChannel: string
{
    case Web = 'web';
    case TwoFactor = 'two_factor';
    case EmailOtp = 'email_otp';
    case Passkey = 'passkey';
    case Remember = 'remember';

    /**
     * Whether a login through this channel proved a second factor.
     */
    public function provesSecondFactor(): bool
    {
        return in_array($this, [self::TwoFactor, self::EmailOtp, self::Passkey], true);
    }
}
