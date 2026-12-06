<div class="flex flex-col gap-6">
    <x-authman::auth-header
        :title="$valid ? __('authman::authman.invitation_title') : __('authman::authman.invitation_invalid_title')"
        :description="$valid ? __('authman::authman.invitation_description', ['email' => $email]) : __('authman::authman.invitation_invalid')"
    />

    @if ($valid)
        <form wire:submit="accept" class="flex flex-col gap-6">
            <flux:input wire:model="password" :label="__('Password')" type="password" required autocomplete="new-password" description:trailing="{{ \VmEngine\Authman\Support\PasswordHint::text() }}" viewable />
            <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" viewable />
            <x-ui::password-generator :model="['password', 'password_confirmation']" :length="16" />
            <flux:button variant="primary" type="submit" class="w-full">{{ __('authman::authman.invitation_submit') }}</flux:button>
        </form>
    @else
        <flux:button variant="primary" :href="route('login')" class="w-full">{{ __('authman::authman.invitation_to_login') }}</flux:button>
    @endif
</div>
