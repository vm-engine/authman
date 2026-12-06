@props(['groups', 'fromRoles' => [], 'effects' => []])
@use('VmEngine\Authman\Support\PermissionCatalog')

<div class="space-y-6">
    @foreach ($groups as $group)
        <div wire:key="user-matrix-{{ $group['slug'] }}">
            <flux:card class="space-y-3">
                <flux:heading>{{ $group['name'] }}</flux:heading>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-zinc-500 dark:text-zinc-400">
                                <th class="py-2 pe-3 text-start font-medium"></th>
                                @foreach ($group['actions'] as $action)
                                    <th class="px-3 py-2 text-center font-medium">{{ PermissionCatalog::actionLabel($action) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['resources'] as $resource)
                                <tr wire:key="user-matrix-{{ $group['slug'] }}-{{ $resource['key'] }}" class="border-t border-zinc-200 dark:border-zinc-700">
                                    <td class="py-2 pe-3 text-zinc-800 dark:text-zinc-200">{{ $resource['label'] }}</td>
                                    @foreach ($group['actions'] as $action)
                                        <td class="px-3 py-1 text-center">
                                            @isset($resource['abilities'][$action])
                                                @switch($effects[$resource['abilities'][$action]] ?? '')
                                                    @case('allow')
                                                        <flux:button size="xs" variant="ghost" icon="check-circle" class="text-green-600! dark:text-green-400!"
                                                            wire:click="cycle(@js($resource['abilities'][$action]))"
                                                            :tooltip="$resource['label'].' '.PermissionCatalog::actionLabel($action).': '.__('authman::authman.cell_allowed')" />
                                                        @break
                                                    @case('deny')
                                                        <flux:button size="xs" variant="ghost" icon="x-circle" class="text-red-600! dark:text-red-400!"
                                                            wire:click="cycle(@js($resource['abilities'][$action]))"
                                                            :tooltip="$resource['label'].' '.PermissionCatalog::actionLabel($action).': '.__('authman::authman.cell_denied')" />
                                                        @break
                                                    @default
                                                        @if (in_array($resource['abilities'][$action], $fromRoles, true))
                                                            <flux:button size="xs" variant="ghost" icon="check" class="text-zinc-400! dark:text-zinc-500!"
                                                                wire:click="cycle(@js($resource['abilities'][$action]))"
                                                                :tooltip="$resource['label'].' '.PermissionCatalog::actionLabel($action).': '.__('authman::authman.cell_from_roles')" />
                                                        @else
                                                            <flux:button size="xs" variant="ghost" icon="minus" class="text-zinc-300! dark:text-zinc-600!"
                                                                wire:click="cycle(@js($resource['abilities'][$action]))"
                                                                :tooltip="$resource['label'].' '.PermissionCatalog::actionLabel($action).': '.__('authman::authman.cell_not_granted')" />
                                                        @endif
                                                @endswitch
                                            @endisset
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </flux:card>
        </div>
    @endforeach
</div>
