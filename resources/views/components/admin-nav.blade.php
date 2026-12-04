@php($links = array_filter($items, fn ($item) => ! isset($item['component'])))
@if ($links)
    <flux:sidebar.group :heading="__('authman::authman.nav_heading')" class="grid">
        @foreach ($links as $item)
            <flux:sidebar.item :icon="$item['icon']" :href="$item['url']" :current="$item['current']" wire:navigate>
                {{ $item['label'] }}
            </flux:sidebar.item>
        @endforeach
    </flux:sidebar.group>
@endif
@foreach ($items as $item)
    @isset($item['component'])
        <x-dynamic-component :component="$item['component']" />
    @endisset
@endforeach
