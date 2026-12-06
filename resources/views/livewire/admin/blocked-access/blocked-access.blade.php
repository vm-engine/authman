<section class="w-full max-w-4xl space-y-8">
    <x-ui::page-header
        :title="__('authman::authman.blocked_title')"
        :description="__('authman::authman.blocked_description')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_blocked')]]"
    />

    <section class="space-y-3">
        <flux:heading>{{ __('authman::authman.blocked_ips') }}</flux:heading>
        @if ($this->ips->isEmpty())
            <x-ui::empty-state icon="globe-alt" :title="__('authman::authman.blocked_ips_empty')" />
        @else
            <flux:card class="py-2!">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('authman::authman.col_ip') }}</flux:table.column>
                    <flux:table.column>{{ __('authman::authman.blocked_until') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->ips as $ip)
                        <flux:table.row :key="'ip-'.$loop->index.'-'.$ip->ip_address">
                            <flux:table.cell class="font-mono">{{ $ip->ip_address }}</flux:table.cell>
                            <flux:table.cell>{{ $ip->blocked_until->format('Y-m-d H:i') }}</flux:table.cell>
                            <flux:table.cell class="text-end">
                                @can('authman.security.update')
                                    <x-ui::confirm-button method="unblockIp" :token="$ip->delete_token" icon="lock-open" color="blue" labelled
                                        :label="__('authman::authman.unblock')" :title="__('authman::authman.unblock_title')"
                                        :message="__('authman::authman.unblock_message', ['ip' => $ip->ip_address])" />
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            </flux:card>
        @endif
    </section>

    <section class="space-y-3">
        <flux:heading>{{ __('authman::authman.locked_accounts') }}</flux:heading>
        @if ($this->lockedUsers->isEmpty())
            <x-ui::empty-state icon="user" :title="__('authman::authman.locked_accounts_empty')" />
        @else
            <flux:card class="py-2!">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('authman::authman.col_login') }}</flux:table.column>
                    <flux:table.column>{{ __('authman::authman.blocked_until') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->lockedUsers as $locked)
                        <flux:table.row :key="'locked-'.$loop->index">
                            <flux:table.cell>
                                <div class="font-medium">{{ $locked->name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $locked->email }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $locked->blocked_until?->format('Y-m-d H:i') }}</flux:table.cell>
                            <flux:table.cell class="text-end">
                                @can('authman.security.update')
                                    <x-ui::confirm-button method="unlockUser" :token="$locked->delete_token" icon="lock-open" color="blue" labelled
                                        :label="__('authman::authman.unlock')" :title="__('authman::authman.unlock_title')"
                                        :message="__('authman::authman.unlock_message', ['name' => $locked->name])" />
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            </flux:card>
        @endif
    </section>
</section>
