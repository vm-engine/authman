<x-dynamic-component
    :component="config('authman.layouts.guest')"
    :title="__('Confirm password')"
>
    <div class="flex flex-col gap-6">
        <x-authman::auth-header
            :title="__('Confirm password')"
            :description="__('This is a secure area of the application. Please confirm your password before continuing.')"
        />

        <x-authman::auth-session-status
            class="text-center"
            :status="session('status')"
        />

        <x-authman::passkey-verify
            options-route="passkey.confirm-options"
            submit-route="passkey.confirm"
            :label="__('Confirm with passkey')"
            :loading-label="__('Confirming...')"
            :separator="__('Or confirm with password')"
        />

        <form
            method="POST"
            action="{{ route('password.confirm.store') }}"
            class="flex flex-col gap-6"
        >
            @csrf

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />

            <flux:button
                variant="primary"
                type="submit"
                class="w-full"
                data-test="confirm-password-button"
            >
                {{ __('Confirm') }}
            </flux:button>
        </form>

        <div class="text-center">
            <flux:button variant="ghost" size="sm" :href="url(config('fortify.home', '/'))">{{ __('authman::authman.cancel') }}</flux:button>
        </div>
    </div>
</x-dynamic-component>
