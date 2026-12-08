<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Computed;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Fortify\RedirectIfEmailOtpRequired;
use VmEngine\Authman\Listeners\RecordSuccessfulLogin;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\CredentialResolver;
use VmEngine\Authman\Support\EmailOtp;
use VmEngine\Authman\Support\Lockout;

/**
 * <livewire:authman::otp-challenge />: the email-code step of a password login.
 */
new class extends Component
{
    public string $code = '';

    /** The address the code went to, with its name hidden: d***@example.com. */
    #[Computed]
    public function maskedEmail(): string
    {
        $email = (string) $this->challengedUser()?->getAttribute('email');
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return $name === '' ? '' : mb_substr($name, 0, 1).'***@'.$domain;
    }

    public function mount(): void
    {
        if ($this->challengedUser() === null) {
            $this->redirectRoute('login');
        }
    }

    public function verify(): void
    {
        $this->validate(['code' => ['required', 'digits:6']]);

        $user = $this->challengedUser();

        if ($user === null) {
            $this->redirectRoute('login');

            return;
        }

        // A blocked IP gets no more guesses here, as on the password and passkey screens.
        $blockedFor = app(Lockout::class)->secondsUntilIpAllowed((string) request()->ip());

        if ($blockedFor !== null) {
            app(AttemptRecorder::class)->failure(request(), LoginChannel::EmailOtp, LoginFailureReason::IpBlocked, $user);
            $this->reset('code');
            $this->addError('code', CredentialResolver::lockoutMessage($blockedFor));

            return;
        }

        if (! app(EmailOtp::class)->verify($user, $this->code)) {
            app(AttemptRecorder::class)->failure(request(), LoginChannel::EmailOtp, LoginFailureReason::EmailOtpFailed, $user);
            app(Lockout::class)->recordIpFailure((string) request()->ip());
            $this->reset('code');
            $this->addError('code', __('authman::authman.otp_invalid'));

            return;
        }

        $remember = (bool) session()->pull(RedirectIfEmailOtpRequired::SESSION_REMEMBER, false);
        session()->forget(RedirectIfEmailOtpRequired::SESSION_USER);

        request()->attributes->set(RecordSuccessfulLogin::CHANNEL_ATTRIBUTE, LoginChannel::EmailOtp);
        Auth::guard((string) config('fortify.guard', 'web'))->login($user, $remember);
        session()->regenerate();

        $this->redirectIntended(default: Fortify::redirects('login'));
    }

    public function resend(): void
    {
        $user = $this->challengedUser();

        if ($user === null) {
            $this->redirectRoute('login');

            return;
        }

        if (app(EmailOtp::class)->send($user)) {
            Flux::toast(variant: 'success', text: __('authman::authman.otp_sent'));
            $this->dispatch('authman-otp-sent');

            return;
        }

        $this->addError('code', __('authman::authman.otp_wait'));
    }

    private function challengedUser(): ?AuthmanUser
    {
        $id = session(RedirectIfEmailOtpRequired::SESSION_USER);

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $user = $id === null ? null : $model::query()->find($id);

        return $user instanceof AuthmanUser && $user->isActive() ? $user : null;
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.guest'))
            ->title(__('authman::authman.otp_title'));
    }
};
