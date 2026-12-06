<div class="flex flex-col gap-6">
    <x-authman::auth-header
        :title="__('authman::authman.password_change_title')"
        :description="$reason === 'forced' ? __('authman::authman.password_change_forced') : __('authman::authman.password_change_expired')"
    />

    <form
        wire:submit="save"
        class="flex flex-col gap-6"
    >
        <flux:input
            wire:model="password"
            :label="__('New password')"
            type="password"
            required
            autocomplete="new-password"
            description:trailing="{{ \VmEngine\Authman\Support\PasswordHint::text() }}"
            viewable
        />
        <flux:input
            wire:model="password_confirmation"
            :label="__('Confirm password')"
            type="password"
            required
            autocomplete="new-password"
            viewable
        />
        <x-ui::password-generator
            :model="['password', 'password_confirmation']"
            :length="16"
        />

        <flux:button
            variant="primary"
            type="submit"
            class="w-full"
        >{{ __('Save') }}</flux:button>
    </form>

    <form
        method="POST"
        action="{{ route('logout') }}"
        class="text-center"
    >
        @csrf
        <button
            type="submit"
            class="text-sm font-medium text-zinc-800 underline underline-offset-4 hover:no-underline dark:text-white"
        >{{ __('Log out') }}</button>
    </form>
</div>
