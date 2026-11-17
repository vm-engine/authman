<?php

declare(strict_types=1);

namespace VmEngine\Authman\Enums;

enum LoginFailureReason: string
{
    case InvalidCredentials = 'invalid_credentials';
    case Locked = 'locked';
    case IpBlocked = 'ip_blocked';
    case Inactive = 'inactive';
    case RecaptchaFailed = 'recaptcha_failed';
    case TwoFactorFailed = 'two_factor_failed';
    case EmailOtpFailed = 'email_otp_failed';
    case PasskeyFailed = 'passkey_failed';
}
