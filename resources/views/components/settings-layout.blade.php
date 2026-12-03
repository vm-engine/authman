@props(['heading' => '', 'subheading' => ''])

<div class="mb-6 w-full">
    <flux:heading
        size="xl"
        level="1"
    >{{ __('authman::authman.settings_heading') }}</flux:heading>
    <flux:subheading
        size="lg"
        class="mb-6"
    >{{ __('authman::authman.settings_description') }}</flux:subheading>
    <flux:separator variant="subtle" />
</div>

<div class="flex items-start max-md:flex-col">
    <div class="me-10 w-full pb-4 md:w-[220px]">
        <flux:navlist aria-label="{{ __('authman::authman.settings_heading') }}">
            <flux:navlist.item
                :href="route('profile.edit')"
                wire:navigate
            >{{ __('authman::authman.profile_title') }}</flux:navlist.item>
            <flux:navlist.item
                :href="route('security.edit')"
                wire:navigate
            >{{ __('authman::authman.security_title') }}</flux:navlist.item>
            <flux:navlist.item
                :href="route('authman.account-activity')"
                wire:navigate
            >{{ __('authman::authman.account_activity_title') }}</flux:navlist.item>
            @foreach (config('authman.profile.extra_links', []) as $link)
                @if (Route::has($link['route']))
                    <flux:navlist.item
                        :href="route($link['route'])"
                        wire:navigate
                    >{{ __($link['label']) }}</flux:navlist.item>
                @endif
            @endforeach
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch max-md:pt-6">
        <flux:heading>{{ $heading }}</flux:heading>
        <flux:subheading>{{ $subheading }}</flux:subheading>

        <div class="mt-5 w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
