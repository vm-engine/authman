<section class="w-full space-y-6">
    <x-ui::page-header
        :title="__('authman::authman.roles_title')"
        :description="__('authman::authman.roles_description')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_roles')]]"
    />

    <x-ui::filter-bar
        :placeholder="__('Search')"
        :active="$this->hasActiveFilters()"
        :total="$this->roles->total()"
        search="search"
        reset="clearFilters"
    >
        <x-slot:actions>
            @can('authman.roles.create')
                <flux:button variant="primary" icon="plus" :href="route('authman.admin.roles.create')" wire:navigate>
                    {{ __('authman::authman.role_new') }}
                </flux:button>
            @endcan
        </x-slot:actions>
    </x-ui::filter-bar>

    @if ($this->roles->isEmpty())
        <x-ui::empty-state icon="shield-check" :title="__('authman::authman.roles_empty')" />
    @else
        <flux:card class="py-2!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">{{ __('authman::authman.role_name') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.role_slug') }}</flux:table.column>
                <flux:table.column>{{ __('authman::authman.role_inherits') }}</flux:table.column>
                <flux:table.column sortable :sorted="$sortField === 'users_count'" :direction="$sortDirection" wire:click="sortBy('users_count')">{{ __('authman::authman.role_users') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->roles as $role)
                    <flux:table.row :key="'role-'.$role->slug">
                        <flux:table.cell variant="strong">
                            {{ $role->name }}
                            @if ($role->isSystem())
                                <flux:badge size="sm" color="red" class="ms-2">{{ __('authman::authman.role_system') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="font-mono text-xs">{{ $role->slug }}</flux:table.cell>
                        <flux:table.cell>{{ $role->inherits->first()?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $role->users_count }}</flux:table.cell>
                        <flux:table.cell class="text-end">
                            <div class="flex justify-end gap-1">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('authman.admin.roles.edit', $role->slug)" :aria-label="__('authman::authman.role_edit')" :tooltip="__('authman::authman.role_edit')" wire:navigate />
                                @can('authman.roles.delete')
                                    @unless ($role->isSystem())
                                        <x-ui::confirm-button
                                            method="delete"
                                            :token="$role->delete_token"
                                            :label="__('Delete')"
                                            :title="__('authman::authman.role_delete_title')"
                                            :message="__('authman::authman.role_delete_message', ['name' => $role->name])"
                                        />
                                    @endunless
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <x-ui::per-page-selector :paginator="$this->roles" />
        </flux:card>
    @endif
</section>
