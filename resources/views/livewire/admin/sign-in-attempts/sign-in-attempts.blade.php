<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('authman::authman.attempts_title') }}</flux:heading>
        <flux:subheading>{{ __('authman::authman.attempts_description') }}</flux:subheading>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('authman::authman.filter_search')" clearable class="lg:col-span-2" />
        <flux:select wire:model.live="channel" :label="__('authman::authman.filter_channel')" label:sr-only>
            <flux:select.option value="">{{ __('authman::authman.filter_channel') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach (\VmEngine\Authman\Enums\LoginChannel::cases() as $option)
                <flux:select.option :value="$option->value">{{ __('authman::authman.channel_'.$option->value) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="result" :label="__('authman::authman.filter_result')" label:sr-only>
            <flux:select.option value="">{{ __('authman::authman.filter_result') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            <flux:select.option value="success">{{ __('authman::authman.result_success') }}</flux:select.option>
            <flux:select.option value="failure">{{ __('authman::authman.result_failure') }}</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="reason" :label="__('authman::authman.filter_reason')" label:sr-only>
            <flux:select.option value="">{{ __('authman::authman.filter_reason') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach (\VmEngine\Authman\Enums\LoginFailureReason::cases() as $option)
                <flux:select.option :value="$option->value">{{ __('authman::authman.reason_'.$option->value) }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="country" :label="__('authman::authman.filter_country')" label:sr-only>
            <flux:select.option value="">{{ __('authman::authman.filter_country') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach ($this->countries as $option)
                <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </flux:select>
        <x-ui::datepicker wire:model.live="from" :placeholder="__('authman::authman.filter_from')" :aria-label="__('authman::authman.filter_from')" />
        <x-ui::datepicker wire:model.live="to" :placeholder="__('authman::authman.filter_to')" :aria-label="__('authman::authman.filter_to')" />
        <flux:button variant="ghost" wire:click="clearFilters">{{ __('authman::authman.filter_clear') }}</flux:button>
    </div>

    @if ($this->attempts->isEmpty())
        <x-ui::empty-state icon="clock" :title="__('authman::authman.attempts_empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortField === 'created_at' || $sortField === 'id'" :direction="$sortDirection" wire:click="sortBy('created_at')">{{ __('authman::authman.col_time') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_login') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_ip') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_country') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_channel') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_result') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_agent') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->attempts as $attempt)
                    <flux:table.row :key="'attempt-'.$loop->index.'-'.$attempt->created_at?->timestamp">
                        <flux:table.cell class="whitespace-nowrap">{{ $attempt->created_at?->format('Y-m-d H:i:s') }}</flux:table.cell>
                        <flux:table.cell>{{ $attempt->user?->name ?? $attempt->login ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="font-mono text-xs">{{ $attempt->ip_address }}</flux:table.cell>
                        <flux:table.cell>{{ $attempt->countryName() ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ __('authman::authman.channel_'.$attempt->channel->value) }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($attempt->succeeded)
                                <flux:badge size="sm" color="green">{{ __('authman::authman.result_success') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="red">{{ $attempt->failure_reason ? __('authman::authman.reason_'.$attempt->failure_reason->value) : __('authman::authman.result_failure') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="max-w-56 truncate text-xs text-zinc-500 dark:text-zinc-400" :title="$attempt->user_agent">{{ $attempt->user_agent }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <x-ui::per-page-selector :paginator="$this->attempts" />
    @endif
</section>
