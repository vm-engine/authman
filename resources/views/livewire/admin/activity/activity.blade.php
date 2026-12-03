<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('authman::authman.activity_title') }}</flux:heading>
        <flux:subheading>{{ __('authman::authman.activity_description') }}</flux:subheading>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2">
            <x-ui::adv-select wire:model.live="user" search-method="searchUsers" load-method="loadUsers"
                :placeholder="__('authman::authman.filter_user')" :search-label="__('authman::authman.filter_user_search')" />
        </div>
        <flux:select wire:model.live="group" :label="__('authman::authman.filter_group')" label:sr-only>
            <flux:select.option value="">{{ __('authman::authman.filter_group') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach ($this->groupOptions as $option)
                <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="subjectType" :label="__('authman::authman.filter_subject_type')" label:sr-only>
            <flux:select.option value="">{{ __('authman::authman.filter_subject_type') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach ($this->subjectTypes as $option)
                <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </flux:select>
        <x-ui::datepicker wire:model.live="from" :placeholder="__('authman::authman.filter_from')" :aria-label="__('authman::authman.filter_from')" />
        <x-ui::datepicker wire:model.live="to" :placeholder="__('authman::authman.filter_to')" :aria-label="__('authman::authman.filter_to')" />
        <div class="flex flex-wrap items-center gap-3 sm:col-span-2 lg:col-span-6">
            <flux:switch wire:model.live="impersonated" :label="__('authman::authman.filter_impersonated')" />
            <flux:button variant="ghost" wire:click="clearFilters">{{ __('authman::authman.filter_clear') }}</flux:button>
        </div>
    </div>

    @if ($this->activities->isEmpty())
        <x-ui::empty-state icon="document-text" :title="__('authman::authman.activity_empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortField === 'created_at' || $sortField === 'id'" :direction="$sortDirection" wire:click="sortBy('created_at')">{{ __('authman::authman.col_time') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_who') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_what') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_subject') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_where') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->activities as $activity)
                    <flux:table.row :key="'activity-'.$activity->id">
                        <flux:table.cell class="whitespace-nowrap">{{ $activity->created_at?->format('Y-m-d H:i:s') }}</flux:table.cell>
                        <flux:table.cell>{{ $activity->actorLabel() }}</flux:table.cell>
                        <flux:table.cell>{{ $activity->sentence() }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($activity->subjectUserKey() !== null && $this->canEditUsers)
                                <flux:link :href="route('authman.admin.users.edit', $activity->subjectUserKey())" wire:navigate>{{ $activity->subjectLabel() }}</flux:link>
                            @else
                                {{ $activity->subjectLabel() ?? '—' }}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            <div class="font-mono text-xs">{{ $activity->ip_address ?? '—' }}</div>
                            @if ($activity->countryName())
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $activity->countryName() }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-end">
                            <flux:button size="sm" variant="ghost" icon="eye" wire:click="showDetails({{ $activity->id }})" :aria-label="__('authman::authman.activity_view')" />
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <x-ui::per-page-selector :paginator="$this->activities" />
    @endif

    <flux:modal name="activity-details" class="w-full max-w-2xl">
        @if ($this->details)
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ $this->details->sentence() }}</flux:heading>
                    <flux:text class="mt-1">{{ $this->details->created_at?->format('Y-m-d H:i:s') }} · {{ $this->details->actorLabel() }}</flux:text>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('authman::authman.col_subject') }}</dt>
                    <dd>{{ $this->details->subjectLabel() ?? '—' }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('authman::authman.col_ip') }}</dt>
                    <dd class="font-mono">{{ $this->details->ip_address ?? '—' }}{{ $this->details->countryName() ? ' · '.$this->details->countryName() : '' }}</dd>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('authman::authman.col_agent') }}</dt>
                    <dd class="break-all">{{ $this->details->user_agent ?: '—' }}</dd>
                    @foreach ($this->details->extras() as $extra)
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ $extra['label'] }}</dt>
                        <dd class="break-words">{{ $extra['value'] }}</dd>
                    @endforeach
                </dl>

                @if ($this->details->changes() !== [])
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('authman::authman.activity_field') }}</flux:table.column>
                            <flux:table.column>{{ __('authman::authman.activity_before') }}</flux:table.column>
                            <flux:table.column>{{ __('authman::authman.activity_after') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->details->changes() as $change)
                                <flux:table.row :key="'change-'.$loop->index">
                                    <flux:table.cell>{{ $change['label'] }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-normal break-words">{{ $change['before'] }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-normal break-words">{{ $change['after'] }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
        @endif
    </flux:modal>
</section>
