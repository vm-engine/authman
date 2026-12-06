{{-- The user_fields declared for 'register', as plain inputs (the register form is not Livewire). --}}
@php $userFields = app(\VmEngine\Authman\Support\UserFields::class); @endphp
@foreach ($userFields->fields('register') as $key => $field)
    <div @if ($userFields->isRequired($field)) data-authman-required @endif>
    @switch($field['type'])
        @case('textarea')
            <flux:textarea name="{{ $key }}" :label="$field['label']" rows="2">{{ old($key) }}</flux:textarea>
            @break
        @case('select')
            <flux:select name="{{ $key }}" :label="$field['label']">
                <flux:select.option value="">—</flux:select.option>
                @foreach ($field['options'] as $option)
                    <flux:select.option :value="$option['value']" :selected="(string) old($key) === $option['value']">{{ $option['label'] }}</flux:select.option>
                @endforeach
            </flux:select>
            @break
        @case('multi-select')
            <flux:checkbox.group :label="$field['label']">
                @foreach ($field['options'] as $option)
                    <flux:checkbox name="{{ $key }}[]" :value="$option['value']" :label="$option['label']" :checked="in_array($option['value'], array_map('strval', (array) old($key, [])), true)" />
                @endforeach
            </flux:checkbox.group>
            @break
        @case('switch')
            <flux:switch name="{{ $key }}" :label="$field['label']" :checked="(bool) old($key)" />
            @break
        @default
            <flux:input name="{{ $key }}" :label="$field['label']" :type="$field['type']" :value="old($key)" />
    @endswitch
    </div>
@endforeach
