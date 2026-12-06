<x-dynamic-component
    :component="config('authman.layouts.guest')"
    :title="__('Register')"
>
    <div class="flex flex-col gap-6">
        <x-authman::auth-header
            :title="__('Create an account')"
            :description="__('Enter your details below to create your account')"
        />

        <!-- Session Status -->
        <x-authman::auth-session-status
            class="text-center"
            :status="session('status')"
        />

        <form
            method="POST"
            action="{{ route('register.store') }}"
            class="flex flex-col gap-6"
        >
            @csrf
            <flux:separator :text="__('authman::authman.register_section_account')" />
            <!-- Name -->
            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            @if (config('authman.username.enabled'))
                <flux:input
                    name="username"
                    :label="__('authman::authman.username_label')"
                    :value="old('username')"
                    type="text"
                    autocomplete="username"
                    description:trailing="{{ __('authman::authman.username_hint') }}"
                />
            @endif

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
            />

            <flux:separator :text="__('authman::authman.register_section_personal')" />

            @if ($fieldsView = config('authman.registration.fields_view'))
                @include($fieldsView)
            @else
                <x-authman::register-fields />
            @endif

            <flux:separator :text="__('authman::authman.register_section_password')" />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                description:trailing="{{ \VmEngine\Authman\Support\PasswordHint::text() }}"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <x-authman::recaptcha />

            <div class="flex items-center justify-end">
                <flux:button
                    type="submit"
                    variant="primary"
                    class="w-full"
                    data-test="register-user-button"
                >
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link
                :href="route('login')"
                wire:navigate
            >{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-dynamic-component>
