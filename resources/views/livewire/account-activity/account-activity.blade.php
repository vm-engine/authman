<section class="w-full">
    <x-authman::settings-layout
        :heading="__('authman::authman.account_activity_title')"
        :subheading="__('authman::authman.account_activity_description')"
    >
        <div class="space-y-10">
            <div class="space-y-3">
                <flux:heading>{{ __('authman::authman.account_signins') }}</flux:heading>
                @forelse ($this->signIns as $attempt)
                    <div wire:key="sign-in-{{ $attempt->id }}" class="flex items-start justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <div class="text-zinc-800 dark:text-zinc-200">{{ $attempt->created_at?->format('Y-m-d H:i') }}</div>
                            <div class="truncate text-xs text-zinc-500 dark:text-zinc-400" title="{{ $attempt->user_agent }}">{{ $attempt->user_agent ?: '—' }}</div>
                            <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $attempt->ip_address }}{{ $attempt->countryName() ? ' · '.$attempt->countryName() : '' }}</div>
                        </div>
                        @if ($attempt->succeeded)
                            <flux:badge size="sm" color="green">{{ __('authman::authman.result_success') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="red">{{ $attempt->failure_reason ? __('authman::authman.reason_'.$attempt->failure_reason->value) : __('authman::authman.result_failure') }}</flux:badge>
                        @endif
                    </div>
                @empty
                    <flux:text>{{ __('authman::authman.account_signins_empty') }}</flux:text>
                @endforelse
                <flux:text class="text-sm">
                    {{ __('authman::authman.account_signins_hint') }}
                    <flux:link :href="route('security.edit')" wire:navigate>{{ __('authman::authman.account_change_password') }}</flux:link>
                </flux:text>
            </div>

            <div class="space-y-3">
                <flux:heading>{{ __('authman::authman.account_actions') }}</flux:heading>
                @forelse ($this->actions as $activity)
                    <div wire:key="action-{{ $activity->id }}" class="text-sm">
                        <div class="text-zinc-800 dark:text-zinc-200">
                            {{ $activity->sentence() }}
                            @if ($activity->subjectLabel())
                                <span class="text-zinc-500 dark:text-zinc-400">· {{ $activity->subjectLabel() }}</span>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                            <span>{{ $activity->created_at?->format('Y-m-d H:i') }}</span>
                            @if ($activity->impersonator_id !== null)
                                <flux:badge size="sm" color="amber">{{ __('authman::authman.account_by_admin') }}</flux:badge>
                            @endif
                        </div>
                    </div>
                @empty
                    <flux:text>{{ __('authman::authman.account_actions_empty') }}</flux:text>
                @endforelse
                <flux:pagination :paginator="$this->actions" />
            </div>
        </div>
    </x-authman::settings-layout>
</section>
