<?php

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Listeners\RecordSuccessfulLogin;
use VmEngine\Authman\Support\Invitations;

/**
 * <livewire:authman::invitation />: an invited user sets their password, then is signed in.
 */
new class extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    #[Locked]
    public bool $valid = false;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $invitation = app(Invitations::class)->find($token);
        $this->valid = $invitation !== null;
        $this->email = (string) $invitation?->user?->getAttribute('email');
    }

    public function accept(): void
    {
        $invitation = app(Invitations::class)->find($this->token);

        if ($invitation === null) {
            $this->valid = false;

            return;
        }

        $this->validate([
            'password' => ['required', 'string', Password::default()],
            'password_confirmation' => ['required', 'same:password'],
        ]);

        $user = app(Invitations::class)->accept($invitation, $this->password);

        if ($user === null) {
            $this->valid = false;

            return;
        }

        request()->attributes->set(RecordSuccessfulLogin::CHANNEL_ATTRIBUTE, LoginChannel::Web);
        Auth::guard((string) config('fortify.guard', 'web'))->login($user);
        session()->regenerate();

        $this->redirect(Fortify::redirects('login'));
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.guest'))
            ->title(__('authman::authman.invitation_title'));
    }
};
