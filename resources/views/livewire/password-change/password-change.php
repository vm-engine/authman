<?php

use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Authman\Contracts\AuthmanUser;

/**
 * <livewire:authman::password-change />: forced (temporary password) or expired password change.
 */
new class extends Component
{
    public string $password = '';

    public string $password_confirmation = '';

    /** 'forced' or 'expired': picks the explanation shown. */
    #[Locked]
    public string $reason = 'expired';

    public function mount(): void
    {
        $user = $this->user();

        if (! $user->mustChangePassword() && ! $user->passwordHasExpired()) {
            $this->redirect(Fortify::redirects('login'));

            return;
        }

        $this->reason = $user->mustChangePassword() ? 'forced' : 'expired';
    }

    public function save(): void
    {
        $user = $this->user();

        $this->validate([
            'password_confirmation' => ['required', 'same:password'],
            'password' => ['required', 'string', Password::default(), function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                if (is_string($value) && Hash::check($value, $user->getAuthPassword())) {
                    $fail(__('authman::authman.password_reused'));
                }
            }],
        ]);

        $user->changePassword($this->password);
        $this->reset('password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('authman::authman.password_changed'));
        $this->redirectIntended(default: Fortify::redirects('login'));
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
            ->title(__('authman::authman.password_change_title'));
    }
};
