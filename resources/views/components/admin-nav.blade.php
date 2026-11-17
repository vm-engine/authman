<flux:sidebar.group :heading="__('authman::authman.nav_heading')" class="grid">
    @foreach ($items as $item)
        <flux:sidebar.item :icon="$item['icon']" :href="$item['url']" :current="$item['current']" wire:navigate>
            {{ $item['label'] }}
        </flux:sidebar.item>
    @endforeach
</flux:sidebar.group>
