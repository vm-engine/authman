<x-dynamic-component
    :component="config('authman.layouts.guest')"
    :title="__('Log in')"
>
    <div class="flex flex-col gap-6">
        <x-authman::auth-header
            :title="__('Log in to your account')"
            :description="config('authman.username.enabled')
                ? __('authman::authman.login_description_username')
                : __('authman::authman.login_description')"
        />

        <x-authman::auth-session-status
            class="text-center"
            :status="session('status')"
        />

        @if (\Laravel\Fortify\Features::enabled(\Laravel\Fortify\Features::passkeys()))
            <x-authman::passkey-verify :separator="config('authman.username.enabled')
                ? __('authman::authman.login_separator_username')
                : __('Or continue with email')" />
        @endif

        <form
            method="POST"
            action="{{ route('login.store') }}"
            class="flex flex-col gap-6"
        >
            @csrf

            <flux:input
                name="login"
                :label="config('authman.username.enabled') ? __('authman::authman.login_label_username') : __(
                    'authman::authman.login_label')"
                :value="old('login')"
                type="text"
                required
                autofocus
                autocomplete="username"
            />

            <flux:field>
                <flux:label>
                    {{ __('Password') }}
                    @if (Route::has('password.request'))
                        <x-slot name="trailing">
                            <flux:link
                                class="text-sm"
                                :href="route('password.request')"
                                wire:navigate
                            >{{ __('Forgot your password?') }}</flux:link>
                        </x-slot>
                    @endif
                </flux:label>
                <flux:input
                    name="password"
                    type="password"
                    required
                    autocomplete="current-password"
                    viewable
                />
                <flux:error name="password" />
            </flux:field>

            <flux:checkbox
                name="remember"
                :label="__('Remember me')"
                :checked="old('remember')"
            />

            <x-authman::recaptcha />

            <flux:button
                variant="primary"
                type="submit"
                class="w-full"
                data-test="login-button"
            >
                {{ __('Log in') }}
            </flux:button>
        </form>

        @if (Route::has('register'))
            <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-zinc-600 dark:text-zinc-400">
                <span>{{ __('Don\'t have an account?') }}</span>
                <flux:link
                    :href="route('register')"
                    wire:navigate
                >{{ __('Sign up') }}</flux:link>
            </div>
        @endif
    </div>
</x-dynamic-component>
