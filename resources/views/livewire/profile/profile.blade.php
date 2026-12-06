<section class="w-full">
    <x-authman::settings-layout
        :heading="__('authman::authman.profile_title')"
        :subheading="__('authman::authman.profile_description')"
    >
        <x-authman::auth-session-status
            class="mb-4"
            :status="session('status')"
        />

        <flux:card>
        <form
            wire:submit="save"
            class="w-full space-y-5"
        >
            <flux:input
                wire:model="name"
                :label="__('Name')"
                type="text"
                required
                autofocus
                autocomplete="name"
            />

            @if (config('authman.username.enabled'))
                <flux:input
                    wire:model="username"
                    :label="__('authman::authman.username_label')"
                    description:trailing="{{ __('authman::authman.username_hint') }}"
                    type="text"
                    autocomplete="username"
                />
            @endif

            <flux:input
                wire:model="email"
                :label="__('Email')"
                type="email"
                required
                autocomplete="email"
            />

            @if ($pendingEmail)
                <flux:callout
                    icon="envelope"
                    variant="secondary"
                >
                    <flux:callout.text>{{ __('authman::authman.email_change_pending', ['email' => $pendingEmail]) }}
                    </flux:callout.text>
                    <x-slot name="actions">
                        <flux:button
                            size="sm"
                            wire:click="cancelEmailChange"
                        >{{ __('authman::authman.email_change_cancel') }}</flux:button>
                    </x-slot>
                </flux:callout>
            @endif

            <x-authman::user-fields screen="profile" />

            <flux:button
                variant="primary"
                type="submit"
            >{{ __('authman::authman.profile_save') }}</flux:button>
        </form>
        </flux:card>

        <section class="mt-10 space-y-4">
            <flux:heading>{{ __('authman::authman.avatar_title') }}</flux:heading>

            @if ($avatarUrl)
                <flux:avatar
                    :src="$avatarUrl"
                    size="xl"
                />
            @endif

            <x-ui::drag-n-drop
                wire:model="avatar"
                :max-size="config('authman.avatar.max_kb')"
                :max-width="config('authman.avatar.max_dimension')"
                :max-height="config('authman.avatar.max_dimension')"
                :error="$errors->first('avatar')"
            />

            <div class="flex gap-2">
                <flux:button
                    variant="primary"
                    wire:click="saveAvatar"
                    :disabled="! $avatar"
                >{{ __('authman::authman.avatar_save') }}</flux:button>
                @if ($avatarUrl)
                    <flux:button
                        variant="ghost"
                        wire:click="removeAvatar"
                    >{{ __('authman::authman.avatar_remove') }}</flux:button>
                @endif
            </div>
        </section>
    </x-authman::settings-layout>
</section>
