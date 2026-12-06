<section class="mx-auto w-full max-w-6xl space-y-6 pb-24">
    <x-ui::page-header
        :title="$userId === null ? __('authman::authman.user_new') : __('authman::authman.user_edit')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_users'), 'url' => route('authman.admin.users.index')], ['label' => ($userId === null ? __('authman::authman.user_new') : __('authman::authman.user_edit'))]]"
    />

    <div class="grid gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="space-y-6 lg:col-span-2" novalidate
            x-data
            x-on:authman-invalid.window="$nextTick(() => $root.querySelector('[data-invalid]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }))">
            <x-authman::error-summary />

            <flux:card class="space-y-6">
                <flux:heading>{{ __('authman::authman.user_section_account') }}</flux:heading>
                <div class="grid items-start gap-6 md:grid-cols-2">
                    <flux:input wire:model="name" :label="__('authman::authman.user_name')" required />
                    <flux:input wire:model="email" :label="__('authman::authman.user_email')" type="email" required />
                    @if (config('authman.username.enabled'))
                        <flux:input wire:model="username" :label="__('authman::authman.user_username')" />
                    @endif
                    <div class="md:col-span-2">
                        <flux:switch wire:model="emailVerified" :label="__('authman::authman.user_email_verified')" />
                    </div>
                </div>
            </flux:card>

            <flux:card class="space-y-6">
                <flux:heading>{{ __('authman::authman.user_section_password') }}</flux:heading>
                @if ($userId === null)
                    <flux:radio.group wire:model.live="passwordMode">
                        <flux:radio value="invite" :label="__('authman::authman.user_password_invite')" :description="__('authman::authman.user_password_invite_hint')" />
                        <flux:radio value="password" :label="__('authman::authman.user_password_set')" />
                    </flux:radio.group>
                @endif
                @if ($userId !== null || $passwordMode === 'password')
                    <div class="grid items-start gap-6 md:grid-cols-2">
                        <flux:input
                            wire:model="password"
                            type="password"
                            viewable
                            autocomplete="new-password"
                            :label="$userId === null ? __('authman::authman.user_password_set') : __('authman::authman.user_password_new')"
                            description:trailing="{{ $userId === null ? '' : __('authman::authman.user_password_new_hint') }}"
                            :required="$userId === null"
                        />
                        <flux:input
                            wire:model="password_confirmation"
                            type="password"
                            viewable
                            autocomplete="new-password"
                            :label="__('authman::authman.user_password_confirm')"
                            :required="$userId === null"
                        />
                    </div>
                    <x-ui::password-generator :model="['password', 'password_confirmation']" :length="16" />
                    <flux:switch wire:model="mustChangePassword" :label="__('authman::authman.user_must_change')" />
                @endif
            </flux:card>

            <flux:card class="space-y-6">
                <flux:heading>{{ __('authman::authman.user_section_access') }}</flux:heading>
                <div class="grid items-start gap-6 md:grid-cols-2">
                    <flux:select wire:model="status" :label="__('authman::authman.user_status')">
                        <flux:select.option value="active">{{ __('authman::authman.status_active') }}</flux:select.option>
                        <flux:select.option value="inactive">{{ __('authman::authman.status_inactive') }}</flux:select.option>
                    </flux:select>
                    <flux:input wire:model="passwordExpiryDays" type="number" min="1" :label="__('authman::authman.user_password_expiry')" description:trailing="{{ __('authman::authman.user_password_expiry_hint') }}" />
                    <flux:field class="md:col-span-2">
                        <flux:label>{{ __('authman::authman.user_roles') }}</flux:label>
                        @if ($canAssignRoles)
                            <x-ui::adv-select wire:model="roles" multiple :options="$this->roleOptions" />
                        @else
                            <div class="flex flex-wrap gap-1">
                                @foreach ($this->roleOptions as $option)
                                    @if (in_array($option['value'], $roles, true))
                                        <flux:badge size="sm">{{ $option['label'] }}</flux:badge>
                                    @endif
                                @endforeach
                            </div>
                            <flux:description>{{ __('authman::authman.user_roles_hint') }}</flux:description>
                        @endif
                        <flux:error name="roles" />
                    </flux:field>
                    <div class="md:col-span-2">
                        <flux:switch wire:model="emailOtp" :label="__('authman::authman.user_email_otp')" />
                    </div>
                </div>
            </flux:card>

            @if ($this->hasExtraFields)
                <flux:card class="space-y-6">
                    <flux:heading>{{ __('authman::authman.user_section_more') }}</flux:heading>
                    <div class="grid items-start gap-6 md:grid-cols-2">
                        <x-authman::user-fields screen="admin" />
                    </div>
                </flux:card>
            @endif

            <x-ui::form-action-bar action="save" :cancel-url="route('authman.admin.users.index')" />
        </form>

        @if ($userId !== null)
            <aside class="space-y-6">
                @if ($this->hasAccountActions)
                    <flux:card class="space-y-3">
                        <flux:heading>{{ __('authman::authman.user_actions') }}</flux:heading>
                        @if ($this->editedUser?->lockedUntil() !== null)
                            <flux:button class="w-full" icon="lock-open" wire:click="unlock">{{ __('authman::authman.user_unlock') }}</flux:button>
                        @endif
                        @if ($this->editedUser?->usesAuthenticatorApp())
                            <x-ui::confirm-button method="resetTwoFactor" icon="device-phone-mobile" labelled
                                :label="__('authman::authman.user_reset_two_factor')" :title="__('authman::authman.user_reset_two_factor_title')"
                                :message="__('authman::authman.user_reset_two_factor_message', ['name' => $name])" />
                        @endif
                        @if ($this->editedUser?->hasPendingInvitation())
                            <flux:button class="w-full" icon="envelope" wire:click="resendInvitation">{{ __('authman::authman.user_resend_invitation') }}</flux:button>
                        @endif
                    </flux:card>
                @endif

                <flux:card class="space-y-3">
                    <flux:heading>{{ __('authman::authman.user_recent_logins') }}</flux:heading>
                    @forelse ($this->recentLogins as $attempt)
                        <div wire:key="login-{{ $loop->index }}" class="flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <div class="text-zinc-800 dark:text-zinc-200">{{ $attempt->created_at?->format('Y-m-d H:i') }}</div>
                                <div class="truncate font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $attempt->ip_address }}</div>
                            </div>
                            @if ($attempt->succeeded)
                                <flux:badge size="sm" color="green">{{ __('authman::authman.channel_'.$attempt->channel->value) }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="red">{{ $attempt->failure_reason ? __('authman::authman.reason_'.$attempt->failure_reason->value) : __('authman::authman.result_failure') }}</flux:badge>
                            @endif
                        </div>
                    @empty
                        <flux:text>{{ __('authman::authman.user_recent_logins_empty') }}</flux:text>
                    @endforelse
                </flux:card>
                @can('authman.activity.read')
                    <flux:card class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <flux:heading>{{ __('authman::authman.user_recent_activity') }}</flux:heading>
                            <flux:link :href="route('authman.admin.activity.index', ['user' => $userId])" wire:navigate class="text-sm">{{ __('authman::authman.activity_view_all') }}</flux:link>
                        </div>
                        @forelse ($this->recentActivity as $activity)
                            <div wire:key="activity-{{ $activity->id }}" class="text-sm">
                                <div class="text-zinc-800 dark:text-zinc-200">{{ $activity->sentence() }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $activity->created_at?->format('Y-m-d H:i') }} · {{ $activity->actorLabel() }}</div>
                            </div>
                        @empty
                            <flux:text>{{ __('authman::authman.user_recent_activity_empty') }}</flux:text>
                        @endforelse
                    </flux:card>
                @endcan
            </aside>
        @endif
    </div>
</section>
