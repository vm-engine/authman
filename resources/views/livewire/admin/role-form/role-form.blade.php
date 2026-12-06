<section class="mx-auto w-full max-w-5xl space-y-6">
    <x-ui::page-header
        :title="$roleSlug === null ? __('authman::authman.role_new') : __('authman::authman.role_edit')"
        :breadcrumbs="[['label' => __('authman::authman.breadcrumb_home'), 'url' => url(config('fortify.home', '/'))], ['label' => __('authman::authman.nav_heading')], ['label' => __('authman::authman.nav_roles'), 'url' => route('authman.admin.roles.index')], ['label' => ($roleSlug === null ? __('authman::authman.role_new') : __('authman::authman.role_edit'))]]"
    />

    @if ($system)
        <flux:callout icon="shield-check" variant="secondary">
            <flux:callout.text>{{ __('authman::authman.role_system_note') }}</flux:callout.text>
        </flux:callout>
    @endif

    <flux:card>
    <form wire:submit="save" class="space-y-6" novalidate
        x-data
        x-on:authman-invalid.window="$nextTick(() => $root.querySelector('[data-invalid]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }))">
        <x-authman::error-summary />

        <div class="grid items-start gap-6 md:grid-cols-2">
            <flux:input wire:model.live.debounce.400ms="name" :label="__('authman::authman.role_name')" required :disabled="$system" />
            <flux:input wire:model="slug" :label="__('authman::authman.role_slug')" :description:trailing="__('authman::authman.role_slug_hint')" required :disabled="$roleSlug !== null" class="font-mono" />
            <flux:textarea wire:model="description" :label="__('authman::authman.role_description')" rows="2" class="md:col-span-2" :disabled="$system" />

            @unless ($system)
                <flux:field class="md:col-span-2">
                    <flux:label>{{ __('authman::authman.role_inherits') }}</flux:label>
                    <x-ui::adv-select wire:model.live="parent" :options="$this->parentOptions" :placeholder="__('authman::authman.role_inherits_none')" />
                    <flux:error name="parent" />
                </flux:field>
            @endunless
        </div>

        @unless ($system)
            @if ($this->unsynced !== [])
                <flux:callout icon="exclamation-triangle" variant="warning">
                    <flux:callout.text>{{ __('authman::authman.matrix_unsynced') }}</flux:callout.text>
                </flux:callout>
            @endif

            <x-authman::permission-matrix
                :groups="$this->groups"
                :selected="$permissions"
                :inherited="$this->inheritedAbilities"
                :parent-name="collect($this->parentOptions)->firstWhere('value', $parent)['label'] ?? ''"
            />

            <x-ui::form-action-bar action="save" :cancel-url="route('authman.admin.roles.index')" />
        @endunless
    </form>
    </flux:card>
</section>
