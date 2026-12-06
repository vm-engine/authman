@props(['screen'])

@php $userFields = app(\VmEngine\Authman\Support\UserFields::class); @endphp
@foreach ($userFields->fields($screen) as $key => $field)
    <div wire:key="user-field-{{ $key }}" @if ($userFields->isRequired($field)) data-authman-required @endif @class(['md:col-span-2' => $field['type'] === 'textarea'])>
        @switch($field['type'])
            @case('textarea')
                <flux:textarea wire:model="fields.{{ $key }}" :label="$field['label']" rows="2" />
                @break
            @case('select')
                <flux:select wire:model="fields.{{ $key }}" :label="$field['label']">
                    <flux:select.option value="">—</flux:select.option>
                    @foreach ($field['options'] as $option)
                        <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                @break
            @case('multi-select')
                <flux:field>
                    <flux:label>{{ $field['label'] }}</flux:label>
                    <x-ui::adv-select wire:model="fields.{{ $key }}" multiple :options="$field['options']" />
                    <flux:error name="fields.{{ $key }}" />
                </flux:field>
                @break
            @case('date')
                <flux:field>
                    <flux:label>{{ $field['label'] }}</flux:label>
                    <x-ui::datepicker wire:model="fields.{{ $key }}" />
                    <flux:error name="fields.{{ $key }}" />
                </flux:field>
                @break
            @case('switch')
                <flux:switch wire:model="fields.{{ $key }}" :label="$field['label']" />
                @break
            @default
                <flux:input wire:model="fields.{{ $key }}" :label="$field['label']" :type="$field['type']" />
        @endswitch
    </div>
@endforeach

@foreach ($userFields->sections($screen) as $section)
    <div wire:key="user-section-{{ $loop->index }}" class="md:col-span-2">
        @include($section->view())
    </div>
@endforeach
