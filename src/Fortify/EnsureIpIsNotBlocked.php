<?php

declare(strict_types=1);

namespace VmEngine\Authman\Fortify;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\CredentialResolver;
use VmEngine\Authman\Support\Lockout;

/**
 * Login pipeline step: refuse every login from a blocked IP, with the lockout message.
 */
final class EnsureIpIsNotBlocked
{
    public function __construct(
        private readonly Lockout $lockout,
        private readonly AttemptRecorder $recorder,
    ) {}

    /**
     * @param  Closure(Request): mixed  $next
     *
     * @throws ValidationException
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $seconds = $this->lockout->secondsUntilIpAllowed((string) $request->ip());

        if ($seconds === null) {
            return $next($request);
        }

        $field = Fortify::username();
        $this->recorder->failure($request, LoginChannel::Web, LoginFailureReason::IpBlocked, null, (string) $request->input($field));

        throw ValidationException::withMessages([$field => CredentialResolver::lockoutMessage($seconds)]);
    }
}
