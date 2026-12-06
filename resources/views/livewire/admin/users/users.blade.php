<section class="w-full space-y-6">
    <x-ui::page-header
        :title="__('authman::authman.users_title')"
        :description="__('authman::authman.users_description')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_users')]]"
    />

    <x-ui::filter-bar
        :placeholder="__('authman::authman.filter_users_search')"
        :active="$this->hasActiveFilters()"
        :total="$this->users->total()"
        search="search"
        reset="clearFilters"
    >
        <x-ui::filter-select model="role" :label="__('authman::authman.filter_role')">
            <flux:select.option value="">{{ __('authman::authman.filter_role') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach ($this->roleOptions as $option)
                <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </x-ui::filter-select>
        <x-ui::filter-select model="status" :label="__('authman::authman.filter_status')">
            <flux:select.option value="">{{ __('authman::authman.filter_status') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            @foreach (['active', 'inactive', 'invited', 'locked'] as $option)
                <flux:select.option :value="$option">{{ __('authman::authman.status_'.$option) }}</flux:select.option>
            @endforeach
        </x-ui::filter-select>
        <x-ui::filter-select model="verified" :label="__('authman::authman.filter_verified')">
            <flux:select.option value="">{{ __('authman::authman.filter_verified') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            <flux:select.option value="yes">{{ __('authman::authman.filter_verified') }}: {{ __('authman::authman.field_yes') }}</flux:select.option>
            <flux:select.option value="no">{{ __('authman::authman.filter_verified') }}: {{ __('authman::authman.field_no') }}</flux:select.option>
        </x-ui::filter-select>
        <x-ui::filter-select model="twoFactor" :label="__('authman::authman.filter_two_factor')">
            <flux:select.option value="">{{ __('authman::authman.filter_two_factor') }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
            <flux:select.option value="yes">{{ __('authman::authman.filter_two_factor') }}: {{ __('authman::authman.field_yes') }}</flux:select.option>
            <flux:select.option value="no">{{ __('authman::authman.filter_two_factor') }}: {{ __('authman::authman.field_no') }}</flux:select.option>
        </x-ui::filter-select>
        @foreach ($this->listedFields as $key => $field)
            <div wire:key="filter-{{ $key }}" class="contents">
                @if (in_array($field['type'], ['select', 'multi-select'], true))
                    <x-ui::filter-select :model="'fieldFilters.'.$key" :label="$field['label']">
                        <flux:select.option value="">{{ $field['label'] }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
                        @foreach ($field['options'] as $option)
                            <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
                        @endforeach
                    </x-ui::filter-select>
                @elseif ($field['type'] === 'switch')
                    <x-ui::filter-select :model="'fieldFilters.'.$key" :label="$field['label']">
                        <flux:select.option value="">{{ $field['label'] }}: {{ __('authman::authman.filter_any') }}</flux:select.option>
                        <flux:select.option value="yes">{{ $field['label'] }}: {{ __('authman::authman.field_yes') }}</flux:select.option>
                        <flux:select.option value="no">{{ $field['label'] }}: {{ __('authman::authman.field_no') }}</flux:select.option>
                    </x-ui::filter-select>
                @elseif ($field['type'] !== 'date')
                    <x-ui::filter-field>
                        <flux:input wire:model.live.debounce.300ms="fieldFilters.{{ $key }}" :placeholder="$field['label']" :aria-label="$field['label']" clearable />
                    </x-ui::filter-field>
                @endif
            </div>
        @endforeach
        @if ($this->softDeletes)
            <div data-filter="deleted" data-filter-label="{{ __('authman::authman.filter_deleted') }}"><div data-filter="deleted" data-filter-label="{{ __('authman::authman.filter_deleted') }}"><flux:switch wire:model.live="deleted" :label="__('authman::authman.filter_deleted')" /></div></div>
        @endif
        <x-slot:actions>
            @can('authman.users.create')
                <flux:button variant="primary" icon="plus" :href="route('authman.admin.users.create')" wire:navigate>
                    {{ __('authman::authman.user_new') }}
                </flux:button>
            @endcan
        </x-slot:actions>
    </x-ui::filter-bar>

    @if ($this->users->isEmpty())
        <x-ui::empty-state icon="users" :title="__('authman::authman.users_empty')" />
    @else
        <flux:card class="py-2!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">{{ __('authman::authman.col_user') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_roles') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.col_status') }}</flux:table.column>
                <flux:table.column sortable :sorted="$sortField === 'last_login_at'" :direction="$sortDirection" wire:click="sortBy('last_login_at')">{{ __('authman::authman.col_last_login') }}</flux:table.column>
                @foreach ($this->listedFields as $field)
                    <flux:table.column>{{ $field['label'] }}</flux:table.column>
                @endforeach
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->users as $user)
                    <flux:table.row :key="'user-'.$user->delete_token">
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="sm" :src="$user->avatarUrl()" :name="$user->name" />
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-zinc-800 dark:text-white">{{ $user->name }}</div>
                                    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $user->email }}</div>
                                    @if ($user->username)
                                        <div class="truncate font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $user->username }}</div>
                                    @endif
                                </div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-wrap gap-1">
                                @foreach ($user->roles as $userRole)
                                    <flux:badge size="sm">{{ $userRole->name }}</flux:badge>
                                @endforeach
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($deleted)
                                <flux:badge size="sm" color="zinc">{{ __('authman::authman.status_deleted') }}</flux:badge>
                            @elseif ($user->lockedUntil() !== null)
                                <flux:badge size="sm" color="amber">{{ __('authman::authman.status_locked') }}</flux:badge>
                            @elseif ($user->invited)
                                <flux:badge size="sm" color="blue">{{ __('authman::authman.status_invited') }}</flux:badge>
                            @elseif (! $user->isActive())
                                <flux:badge size="sm" color="zinc">{{ __('authman::authman.status_inactive') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="green">{{ __('authman::authman.status_active') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $user->last_login_at?->diffForHumans() ?? __('authman::authman.never') }}</flux:table.cell>
                        @foreach ($this->listedFields as $key => $field)
                            <flux:table.cell>{{ app(\VmEngine\Authman\Support\UserFields::class)->display($field, $user->getAttribute($key)) }}</flux:table.cell>
                        @endforeach
                        <flux:table.cell class="text-end">
                            <div class="flex justify-end gap-1">
                                @if ($deleted)
                                    @if ($this->can['delete'])
                                        <x-ui::confirm-button method="restore" :token="$user->delete_token" icon="arrow-uturn-left" color="blue"
                                            :label="__('authman::authman.user_restore')" :title="__('authman::authman.user_restore_title')"
                                            :message="__('authman::authman.user_restore_message', ['name' => $user->name])" />
                                    @endif
                                    @if ($this->can['force_delete'])
                                        <x-ui::confirm-button method="forceDelete" :token="$user->delete_token"
                                            :label="__('authman::authman.user_force_delete')" :title="__('authman::authman.user_force_delete_title')"
                                            :message="__('authman::authman.user_delete_permanent_message', ['name' => $user->name])" />
                                    @endif
                                @else
                                    @if ($this->can['update'])
                                        <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('authman.admin.users.edit', $user->getKey())" :aria-label="__('authman::authman.user_edit')" :tooltip="__('authman::authman.user_edit')" wire:navigate />
                                    @endif
                                    @if ($this->can['permissions'])
                                        <flux:button size="sm" variant="ghost" icon="key" :href="route('authman.admin.users.permissions', $user->getKey())" :aria-label="__('authman::authman.user_permissions')" :tooltip="__('authman::authman.user_permissions')" wire:navigate />
                                    @endif
                                    @if ($this->can['impersonate'])
                                        @if (! $user->roles->contains('slug', $this->superAdminSlug) && (string) $user->getKey() !== (string) auth()->id())
                                            <x-ui::confirm-button method="impersonate" :token="$user->delete_token" icon="user-circle" color="blue"
                                                :label="__('authman::authman.impersonate')" :title="__('authman::authman.impersonate_title', ['name' => $user->name])"
                                                :message="__('authman::authman.impersonate_message')" :confirm-text="__('authman::authman.impersonate')" />
                                        @endif
                                    @endif
                                    @if ($this->can['delete'])
                                        <x-ui::confirm-button method="delete" :token="$user->delete_token"
                                            :label="__('authman::authman.user_delete')" :title="__('authman::authman.user_delete_title')"
                                            :message="$this->softDeletes ? __('authman::authman.user_delete_message', ['name' => $user->name]) : __('authman::authman.user_delete_permanent_message', ['name' => $user->name])" />
                                    @endif
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <x-ui::per-page-selector :paginator="$this->users" />
        </flux:card>
    @endif
</section>
