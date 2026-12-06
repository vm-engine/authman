<section class="w-full max-w-5xl space-y-6 pb-24">
    <div>
        <flux:link :href="route('authman.admin.roles.index')" wire:navigate class="text-sm">← {{ __('authman::authman.back') }}</flux:link>
        <flux:heading size="xl" level="1" class="mt-2">
            {{ $roleSlug === null ? __('authman::authman.role_new') : __('authman::authman.role_edit') }}
        </flux:heading>
    </div>

    @if ($system)
        <flux:callout icon="shield-check" variant="secondary">
            <flux:callout.text>{{ __('authman::authman.role_system_note') }}</flux:callout.text>
        </flux:callout>
    @endif

    <flux:card>
    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-6 md:grid-cols-2">
            <flux:input wire:model.live.debounce.400ms="name" :label="__('authman::authman.role_name')" required :disabled="$system" />
            <flux:input wire:model="slug" :label="__('authman::authman.role_slug')" :description="__('authman::authman.role_slug_hint')" required :disabled="$roleSlug !== null" class="font-mono" />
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
                :inherited="$this->inheritedAbilities"
                :parent-name="collect($this->parentOptions)->firstWhere('value', $parent)['label'] ?? ''"
            />

            <x-ui::form-action-bar action="save" :cancel-url="route('authman.admin.roles.index')" />
        @endunless
    </form>
    </flux:card>
</section>
