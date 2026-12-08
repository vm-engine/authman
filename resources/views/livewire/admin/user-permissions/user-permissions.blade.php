<section class="w-full max-w-5xl space-y-6 pb-24">
    <x-ui::page-header
        :title="__('authman::authman.user_permissions_title', ['name' => $userName])"
        :description="__('authman::authman.user_permissions_description')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_users'), 'url' => route('authman.admin.users.index')], ['label' => __('authman::authman.user_permissions')]]"
    />

    <form wire:submit="save" class="space-y-6">
        <flux:text>{{ __('authman::authman.matrix_legend') }}</flux:text>

        <x-authman::user-permission-matrix
            :groups="$this->groups"
            :from-roles="$this->fromRoles"
            :effects="array_column($overrides, 'effect', 'ability')"
        />

        <flux:card class="space-y-3">
            <flux:heading>{{ __('authman::authman.overrides_title') }}</flux:heading>
            <flux:error name="overrides" />
            @forelse ($overrides as $index => $override)
                {{-- The index is in the key: a removal re-creates the rows below it, so each
                     wire:ignore'd date picker binds to its new position. --}}
                <div wire:key="override-{{ $index }}-{{ $override['ability'] }}" class="grid items-center gap-3 sm:grid-cols-[1fr_auto_12rem_auto]">
                    <div class="min-w-0 text-sm">
                        <div class="text-zinc-800 dark:text-zinc-200">{{ app(\VmEngine\Authman\Support\PermissionCatalog::class)->label($override['ability']) }}</div>
                        <div class="truncate font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $override['ability'] }}</div>
                    </div>
                    <flux:badge size="sm" :color="$override['effect'] === 'deny' ? 'red' : 'green'">
                        {{ $override['effect'] === 'deny' ? __('authman::authman.cell_denied') : __('authman::authman.cell_allowed') }}
                    </flux:badge>
                    <div>
                        <x-ui::datepicker
                            wire:model="overrides.{{ $index }}.expires_at"
                            :placeholder="__('authman::authman.override_no_expiry')"
                            :aria-label="__('authman::authman.override_expires')"
                            :options="['minDate' => 'today']"
                        />
                        <flux:error name="overrides.{{ $index }}.expires_at" />
                    </div>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="remove({{ $index }})" :aria-label="__('authman::authman.override_remove')" :tooltip="__('authman::authman.override_remove')" />
                </div>
            @empty
                <flux:text>{{ __('authman::authman.overrides_empty') }}</flux:text>
            @endforelse
        </flux:card>

        <x-ui::form-action-bar action="save" :cancel-url="route('authman.admin.users.index')" :hint="false" />
    </form>
</section>
