<section class="w-full">
    <x-authman::settings-layout
        :heading="__('Update password')"
        :subheading="__('Ensure your account is using a long, random password to stay secure')"
    >
        <form
            wire:submit="updatePassword"
            class="space-y-6"
        >
            <flux:input
                wire:model="current_password"
                :label="__('Current password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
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
            <flux:button
                variant="primary"
                type="submit"
            >{{ __('Save') }}</flux:button>
        </form>

        @if ($canManageTwoFactor)
            <section class="mt-12">
                <flux:heading>{{ __('Two-factor authentication') }}</flux:heading>
                <flux:subheading>{{ __('Manage your two-factor authentication settings') }}</flux:subheading>

                <div
                    class="mt-4 space-y-4 text-sm"
                    wire:cloak
                >
                    @if ($twoFactorEnabled)
                        <flux:text>
                            {{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}
                        </flux:text>
                        <x-ui::confirm-button
                            method="disableTwoFactor"
                            icon="shield-exclamation"
                            labelled
                            :label="__('Disable 2FA')"
                            :title="__('authman::authman.disable_2fa_title')"
                            :message="__('authman::authman.disable_2fa_message')"
                        />
                        <livewire:authman::recovery-codes :$requiresConfirmation />
                    @else
                        <flux:text variant="subtle">
                            {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                        </flux:text>
                        <flux:modal.trigger name="two-factor-setup-modal">
                            <flux:button
                                variant="primary"
                                wire:click="$dispatch('start-two-factor-setup')"
                            >{{ __('Enable 2FA') }}</flux:button>
                        </flux:modal.trigger>
                        <livewire:authman::two-factor-setup :requires-confirmation="$requiresConfirmation" />
                    @endif
                </div>
            </section>
        @endif

        @if ($emailOtpAvailable)
            <section class="mt-12 space-y-3">
                <flux:heading>{{ __('authman::authman.email_otp_title') }}</flux:heading>
                <flux:subheading>{{ __('authman::authman.email_otp_description') }}</flux:subheading>

                <flux:switch
                    wire:model.live="emailOtpEnabled"
                    :label="__('authman::authman.email_otp_label')"
                    :disabled="$emailOtpRequired"
                />

                @if ($emailOtpRequired)
                    <flux:text variant="subtle">{{ __('authman::authman.email_otp_required') }}</flux:text>
                @elseif ($twoFactorEnabled)
                    <flux:text variant="subtle">{{ __('authman::authman.email_otp_app_wins') }}</flux:text>
                @endif
            </section>
        @endif

        @if ($canManagePasskeys)
            <section class="mt-12">
                <flux:heading>{{ __('Passkeys') }}</flux:heading>
                <flux:subheading>{{ __('Manage your passkeys for passwordless sign-in') }}</flux:subheading>

                <div
                    class="mt-6 space-y-6 text-sm"
                    wire:cloak
                >
                    <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                        @forelse ($passkeys as $passkey)
                            <div
                                wire:key="passkey-{{ $loop->index }}"
                                class="flex items-center justify-between p-4 {{ !$loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}"
                            >
                                <div class="flex items-center gap-4">
                                    <div
                                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                        <flux:icon.key class="size-5 text-zinc-500 dark:text-zinc-400" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <p class="font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                            @if ($passkey['authenticator'])
                                                <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                            @endif
                                        </div>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                            @if ($passkey['last_used_at_diff'])
                                                <span
                                                    class="mx-1 opacity-50">/</span>{{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <x-ui::confirm-button
                                    method="removePasskey"
                                    :token="$passkey['token']"
                                    :label="__('Remove passkey')"
                                    :title="__('authman::authman.passkey_remove_title')"
                                    :message="__('authman::authman.passkey_remove_message')"
                                />
                            </div>
                        @empty
                            <x-ui::empty-state
                                icon="key"
                                :title="__('No passkeys yet')"
                                :text="__('Add a passkey to sign in without a password')"
                            />
                        @endforelse
                    </div>

                    <x-authman::passkey-registration />
                </div>
            </section>
        @endif
    </x-authman::settings-layout>
</section>
