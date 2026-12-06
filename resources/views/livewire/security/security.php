<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Models\Passkey;

/**
 * <livewire:authman::security />: password, authenticator app, passkeys (removed by delete
 * token, never by id) and email codes.
 */
new class extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    #[Locked]
    public bool $canManageTwoFactor = false;

    #[Locked]
    public bool $twoFactorEnabled = false;

    #[Locked]
    public bool $requiresConfirmation = false;

    #[Locked]
    public bool $canManagePasskeys = false;

    /** @var list<array{token: string, name: string, authenticator: string|null, created_at_diff: string, last_used_at_diff: string|null}> */
    #[Locked]
    public array $passkeys = [];

    #[Locked]
    public bool $emailOtpAvailable = false;

    #[Locked]
    public bool $emailOtpRequired = false;

    public bool $emailOtpEnabled = false;

    public function mount(): void
    {
        $user = $this->user();

        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && $user->getAttribute('two_factor_confirmed_at') === null) {
                app(DisableTwoFactorAuthentication::class)($user);
            }

            $this->twoFactorEnabled = $user->usesAuthenticatorApp();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }

        $this->emailOtpAvailable = (bool) config('authman.email_otp.enabled');
        $ownChoice = (bool) $user->getAttribute('email_otp_enabled');
        $this->emailOtpRequired = $this->emailOtpAvailable && ! $ownChoice && $user->requiresEmailOtp();
        // A role that requires codes shows the (disabled) switch as on, matching what happens at login.
        $this->emailOtpEnabled = $ownChoice || $this->emailOtpRequired;
    }

    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::default()],
                'password_confirmation' => ['required', 'same:password'],
            ]);
        } catch (ValidationException $exception) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $exception;
        }

        $this->user()->changePassword($validated['password']);
        $this->reset('current_password', 'password', 'password_confirmation');
        Flux::toast(variant: 'success', text: __('Password updated.'));
    }

    public function loadPasskeys(): void
    {
        $this->passkeys = $this->user()->passkeys()->latest()->get()
            ->map(fn (Passkey $passkey): array => [
                'token' => $passkey->delete_token,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->values()
            ->all();
    }

    public function removePasskey(string $token): void
    {
        $id = Passkey::validateDeleteToken($token);
        $passkey = $id === false ? null : $this->user()->passkeys()->whereKey($id)->first();

        if (! $passkey instanceof Passkey) {
            Flux::toast(variant: 'danger', text: __('authman::authman.invalid_delete_token'));

            return;
        }

        app(DeletePasskey::class)($this->user(), $passkey);
        $this->loadPasskeys();
        Flux::toast(variant: 'success', text: __('authman::authman.passkey_removed'));
    }

    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    public function disableTwoFactor(): void
    {
        app(DisableTwoFactorAuthentication::class)($this->user());
        $this->twoFactorEnabled = false;
    }

    public function updatedEmailOtpEnabled(bool $value): void
    {
        $this->user()->forceFill(['email_otp_enabled' => $value])->save();
        Flux::toast(variant: 'success', text: $value ? __('authman::authman.email_otp_on') : __('authman::authman.email_otp_off'));
    }

    private function user(): Model&AuthmanUser
    {
        $user = Auth::user();
        abort_unless($user instanceof Model && $user instanceof AuthmanUser, 403);

        return $user;
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__('authman::authman.security_title'));
    }
};
