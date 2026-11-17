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
        <flux:button
            variant="ghost"
            size="sm"
            type="submit"
        >{{ __('Log out') }}</flux:button>
    </form>
</div>
