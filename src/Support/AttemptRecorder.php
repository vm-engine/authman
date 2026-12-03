<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Events\LoginFailed;
use VmEngine\Authman\Events\UserLoggedIn;
use VmEngine\Authman\Models\LoginAttempt;

/**
 * Writes login_attempts rows and fires the matching authman event.
 */
final class AttemptRecorder
{
    public function __construct(private readonly GeoIp $geoIp) {}

    public function failure(
        Request $request,
        LoginChannel $channel,
        LoginFailureReason $reason,
        ?AuthmanUser $user = null,
        ?string $login = null,
    ): void {
        $this->record($request, $channel, false, $reason, $user, $login);
        LoginFailed::dispatch($channel, $reason, $user, $login, $request->ip());
    }

    public function success(Request $request, LoginChannel $channel, AuthmanUser $user): void
    {
        $this->record($request, $channel, true, null, $user, null);
        UserLoggedIn::dispatch($user, $channel);
    }

    private function record(
        Request $request,
        LoginChannel $channel,
        bool $succeeded,
        ?LoginFailureReason $reason,
        ?AuthmanUser $user,
        ?string $login,
    ): void {
        LoginAttempt::query()->create([
            'user_id' => $user?->getAuthIdentifier(),
            'login' => $login === null ? null : Str::limit($login, 250, ''),
            'ip_address' => $request->ip(),
            'country_code' => $this->geoIp->forRequest($request),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'channel' => $channel,
            'succeeded' => $succeeded,
            'failure_reason' => $reason,
        ]);
    }
}
