@props(['groups', 'inherited' => [], 'parentName' => '', 'selected' => []])
@use('VmEngine\Authman\Support\PermissionCatalog')

@php
    // A "select all" box covers the abilities the role can change (not the inherited ones); it is
    // checked when all are on, and indeterminate when only some are.
    $state = function (array $abilities) use ($inherited, $selected): array {
        $own = array_values(array_diff($abilities, $inherited));
        $on = count(array_intersect($own, $selected));

        return ['disabled' => $own === [], 'all' => $own !== [] && $on === count($own), 'some' => $on > 0 && $on < count($own)];
    };
@endphp

<div class="authman-matrix space-y-6">
    @foreach ($groups as $group)
        @php
            $groupState = $state(array_merge(...array_map(fn (array $row): array => array_values($row['abilities']), $group['resources'])));
        @endphp
        <div wire:key="matrix-{{ $group['slug'] }}">
            <flux:card class="space-y-3">
                <div class="flex items-center justify-between gap-4">
                    <flux:heading>{{ $group['name'] }}</flux:heading>
                    <flux:checkbox
                        :label="__('authman::authman.matrix_all')"
                        :checked="$groupState['all']"
                        :indeterminate="$groupState['some']"
                        :disabled="$groupState['disabled']"
                        wire:click="toggleGroup('{{ $group['slug'] }}')"
                    />
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-zinc-600 dark:text-zinc-300">
                                <th class="py-2 pe-3 text-start font-medium"></th>
                                @foreach ($group['actions'] as $action)
                                    <th class="px-3 py-2 text-center font-medium">{{ PermissionCatalog::actionLabel($action) }}</th>
                                @endforeach
                                <th class="min-w-16 ps-3 py-2 text-center font-medium">{{ __('authman::authman.matrix_all') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['resources'] as $resource)
                                @php $rowState = $state(array_values($resource['abilities'])); @endphp
                                <tr wire:key="matrix-{{ $group['slug'] }}-{{ $resource['key'] }}" class="border-t border-zinc-200 dark:border-zinc-700">
                                    <td class="py-2 pe-3 text-zinc-800 dark:text-zinc-200">{{ $resource['label'] }}</td>
                                    @foreach ($group['actions'] as $action)
                                        <td class="px-3 py-2 text-center">
                                            @isset($resource['abilities'][$action])
                                                @if (in_array($resource['abilities'][$action], $inherited, true))
                                                    {{-- The tooltip becomes the accessible name (aria-labelledby), so it carries the cell's context. --}}
                                                    <flux:tooltip :content="$resource['label'].' '.PermissionCatalog::actionLabel($action).': '.__('authman::authman.matrix_inherited', ['role' => $parentName])">
                                                        <flux:checkbox checked disabled class="inline-flex" />
                                                    </flux:tooltip>
                                                @else
                                                    <flux:checkbox wire:model.live="permissions" :value="$resource['abilities'][$action]" class="inline-flex" :aria-label="$resource['label'].' '.PermissionCatalog::actionLabel($action)" />
                                                @endif
                                            @endisset
                                        </td>
                                    @endforeach
                                    <td class="ps-3 py-2 text-center">
                                        <flux:checkbox
                                            class="inline-flex"
                                            :checked="$rowState['all']"
                                            :indeterminate="$rowState['some']"
                                            :disabled="$rowState['disabled']"
                                            :aria-label="__('authman::authman.matrix_all').' '.$resource['label']"
                                            wire:click="toggleRow('{{ $resource['key'] }}')"
                                        />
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
