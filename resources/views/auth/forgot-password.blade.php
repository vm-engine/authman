<x-dynamic-component :component="config('authman.layouts.guest')" :title="__('Forgot password')">
    <div class="flex flex-col gap-6">
        <x-authman::auth-header :title="__('Forgot password')" :description="__('Enter your email to receive a password reset link')" />

        <!-- Session Status -->
        <x-authman::auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                type="email"
                required
                autofocus
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="email-password-reset-link-button">
                {{ __('Email password reset link') }}
            </flux:button>
        </form>

        <div class="text-center text-sm">
            <flux:link :href="route('login')" wire:navigate>{{ __('authman::authman.back_to_login') }}</flux:link>
        </div>
    </div>
</x-dynamic-component>
