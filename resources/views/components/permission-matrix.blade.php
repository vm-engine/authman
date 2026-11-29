@props(['groups', 'inherited' => [], 'parentName' => ''])

<div class="space-y-6">
    @foreach ($groups as $group)
        <div wire:key="matrix-{{ $group['slug'] }}">
            <flux:card class="space-y-3">
                <div class="flex items-center justify-between gap-4">
                    <flux:heading>{{ $group['name'] }}</flux:heading>
                    <flux:button size="sm" variant="ghost" wire:click="toggleGroup(@js($group['slug']))">{{ __('authman::authman.matrix_all') }}</flux:button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-zinc-500 dark:text-zinc-400">
                                <th class="py-2 pe-3 text-start font-medium"></th>
                                @foreach ($group['actions'] as $action)
                                    <th class="px-3 py-2 text-center font-medium">{{ Str::headline($action) }}</th>
                                @endforeach
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['resources'] as $resource)
                                <tr wire:key="matrix-{{ $group['slug'] }}-{{ $resource['key'] }}" class="border-t border-zinc-200 dark:border-zinc-700">
                                    <td class="py-2 pe-3 text-zinc-800 dark:text-zinc-200">{{ $resource['label'] }}</td>
                                    @foreach ($group['actions'] as $action)
                                        <td class="px-3 py-2 text-center">
                                            @isset($resource['abilities'][$action])
                                                @if (in_array($resource['abilities'][$action], $inherited, true))
                                                    {{-- The tooltip becomes the accessible name (aria-labelledby), so it carries the cell's context. --}}
                                                    <flux:tooltip :content="$resource['label'].' '.Str::headline($action).': '.__('authman::authman.matrix_inherited', ['role' => $parentName])">
                                                        <flux:checkbox checked disabled class="inline-flex" />
                                                    </flux:tooltip>
                                                @else
                                                    <flux:checkbox wire:model="permissions" :value="$resource['abilities'][$action]" class="inline-flex" :aria-label="$resource['label'].' '.Str::headline($action)" />
                                                @endif
                                            @endisset
                                        </td>
                                    @endforeach
                                    <td class="ps-3 text-end">
                                        <flux:button size="xs" variant="subtle" wire:click="toggleRow(@js($resource['key']))">{{ __('authman::authman.matrix_all') }}</flux:button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </flux:card>
        </div>
    @endforeach
</div>
