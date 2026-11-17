<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\CredentialResolver;
use VmEngine\Authman\Support\EmailOtp;
use VmEngine\Authman\Support\Lockout;
use VmEngine\Authman\Support\SecondFactor;

/**
 * <livewire:authman::verify-identity />: authenticator-app or email code for a signed-in user.
 */
new class extends Component
{
    /** 'app' or 'email'. */
    #[Locked]
    public string $method = 'email';

    public string $code = '';

    public function mount(): void
    {
        $user = $this->user();
        $this->method = app(SecondFactor::class)->method($user);
        app(SecondFactor::class)->start($user);
    }

    public function verify(): void
    {
        $this->validate(['code' => ['required', 'string', 'max:12']]);
        $user = $this->user();
        $throttleKey = 'authman:verify-identity:'.$user->getAuthIdentifier();

        // Per account, whatever the IP: the pace of Fortify's two-factor challenge (5 a minute).
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->reset('code');
            $this->addError('code', CredentialResolver::lockoutMessage(RateLimiter::availableIn($throttleKey)));

            return;
        }

        if (! app(SecondFactor::class)->verify($user, $this->code)) {
            RateLimiter::hit($throttleKey, 60);
            $usesApp = $this->method === 'app';
            app(AttemptRecorder::class)->failure(
                request(),
                $usesApp ? LoginChannel::TwoFactor : LoginChannel::EmailOtp,
                $usesApp ? LoginFailureReason::TwoFactorFailed : LoginFailureReason::EmailOtpFailed,
                $user,
            );
            app(Lockout::class)->recordIpFailure((string) request()->ip());
            $this->reset('code');
            $this->addError('code', __('authman::authman.otp_invalid'));

            return;
        }

        RateLimiter::clear($throttleKey);
        app(SecondFactor::class)->markPassed($user);
        $this->redirectIntended(default: Fortify::redirects('login'));
    }

    public function resend(): void
    {
        if ($this->method === 'email' && app(EmailOtp::class)->send($this->user())) {
            Flux::toast(variant: 'success', text: __('authman::authman.otp_sent'));

            return;
        }

        $this->addError('code', __('authman::authman.otp_wait'));
    }

    private function user(): AuthmanUser
    {
        $user = Auth::user();
        abort_unless($user instanceof AuthmanUser, 403);

        return $user;
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.guest'))
            ->title(__('authman::authman.verify_identity_title'));
    }
};
