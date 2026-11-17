<?php

declare(strict_types=1);

namespace VmEngine\Authman\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\CredentialResolver;
use VmEngine\Authman\Support\Lockout;

/**
 * In the web group, acting only on Fortify's passkey.login route (which bypasses the login
 * pipeline): refuse blocked IPs, and record failed verifications toward the IP block.
 */
final class GuardPasskeyLogin
{
    public function __construct(
        private readonly Lockout $lockout,
        private readonly AttemptRecorder $recorder,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('passkey.login')) {
            return $next($request);
        }

        $ip = (string) $request->ip();
        $seconds = $this->lockout->secondsUntilIpAllowed($ip);

        if ($seconds !== null) {
            $this->recorder->failure($request, LoginChannel::Passkey, LoginFailureReason::IpBlocked);

            return response()->json(['message' => CredentialResolver::lockoutMessage($seconds)], 429);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 422) {
            $this->recorder->failure($request, LoginChannel::Passkey, LoginFailureReason::PasskeyFailed);
            $this->lockout->recordIpFailure($ip);
        }

        return $response;
    }
}
