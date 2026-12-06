<section class="w-full space-y-6">
    <x-ui::page-header
        :title="__('authman::authman.activity_title')"
        :description="__('authman::authman.activity_description')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_activity')]]"
    />

    <x-ui::filter-bar
        :search="false"
        :active="$this->hasActiveFilters()"
        :total="$this->activities->total()"
        reset="clearFilters"
    >
        <x-ui::filter-field model="user" :label="__('authman::authman.filter_user')">
            <x-ui::adv-select wire:model.live="user" search-method="searchUsers" load-method="loadUsers"
                :placeholder="__('authman::authman.filter_user')" :search-label="__('authman::authman.filter_user_search')" />
        </x-ui::filter-field>
        <x-ui::filter-select model="group" :label="__('authman::authman.filter_group')">
            <flux:select.option value="">{{ __('authman::authman.filter_group') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach ($this->groupOptions as $option)
                <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </x-ui::filter-select>
        <x-ui::filter-select model="subjectType" :label="__('authman::authman.filter_subject_type')">
            <flux:select.option value="">{{ __('authman::authman.filter_subject_type') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach ($this->subjectTypes as $option)
                <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </x-ui::filter-select>
        <x-ui::filter-field model="from" :label="__('authman::authman.filter_from')"><x-ui::datepicker wire:model.live="from" :placeholder="__('authman::authman.filter_from')" :aria-label="__('authman::authman.filter_from')" /></x-ui::filter-field>
        <x-ui::filter-field model="to" :label="__('authman::authman.filter_to')"><x-ui::datepicker wire:model.live="to" :placeholder="__('authman::authman.filter_to')" :aria-label="__('authman::authman.filter_to')" /></x-ui::filter-field>
        <div data-filter="impersonated" data-filter-label="{{ __('authman::authman.filter_impersonated') }}"><div data-filter="impersonated" data-filter-label="{{ __('authman::authman.filter_impersonated') }}"><flux:switch wire:model.live="impersonated" :label="__('authman::authman.filter_impersonated')" /></div></div>
    </x-ui::filter-bar>

    @if ($this->activities->isEmpty())
        <x-ui::empty-state icon="document-text" :title="__('authman::authman.activity_empty')" />
    @else
        <flux:card class="py-2!">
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
                            <flux:button size="sm" variant="ghost" icon="eye" wire:click="showDetails({{ $activity->id }})" :aria-label="__('authman::authman.activity_view')" :tooltip="__('authman::authman.activity_view')" />
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <x-ui::per-page-selector :paginator="$this->activities" />
        </flux:card>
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
