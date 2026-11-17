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
use VmEngine\Authman\Support\Recaptcha;

/**
 * Login pipeline step: when reCAPTCHA is on, the token must verify before credentials are checked.
 */
final class VerifyRecaptcha
{
    public function __construct(
        private readonly Recaptcha $recaptcha,
        private readonly AttemptRecorder $recorder,
    ) {}

    /**
     * @param  Closure(Request): mixed  $next
     *
     * @throws ValidationException
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (! $this->recaptcha->enabled()
            || $this->recaptcha->verify((string) $request->input('g-recaptcha-response'), (string) $request->ip())) {
            return $next($request);
        }

        $this->recorder->failure($request, LoginChannel::Web, LoginFailureReason::RecaptchaFailed, null, (string) $request->input(Fortify::username()));

        throw ValidationException::withMessages(['recaptcha' => __('authman::authman.recaptcha_failed')]);
    }
}
