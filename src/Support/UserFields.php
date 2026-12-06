<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use VmEngine\Authman\Contracts\UserFormSection;

/**
 * The host's extra user data. Declared fields (config authman.user_fields) are saved onto the
 * user model; custom sections (authman.user_sections) save themselves. A screen is 'admin'
 * (the user form) or 'profile'. Livewire binds fields to "fields.<key>", sections to "extra.<key>".
 */
final class UserFields
{
    public const TYPES = ['text', 'textarea', 'email', 'number', 'select', 'multi-select', 'date', 'switch'];

    /**
     * @return array<string, array{label: string, type: string, rules: list<mixed>, options: list<array{value: string, label: string}>, on: list<string>, list: bool}>
     */
    public function fields(string $screen): array
    {
        return array_filter($this->all(), static fn (array $field): bool => in_array($screen, $field['on'], true));
    }

    /**
     * @param  array{rules: list<mixed>}  $field
     */
    public function isRequired(array $field): bool
    {
        return in_array('required', $field['rules'], true);
    }

    /**
     * Fields shown as columns and filters on the user list, whatever their screens.
     *
     * @return array<string, array{label: string, type: string, rules: list<mixed>, options: list<array{value: string, label: string}>, on: list<string>, list: bool}>
     */
    public function listed(): array
    {
        return array_filter($this->all(), static fn (array $field): bool => $field['list']);
    }

    /**
     * @return list<UserFormSection>
     */
    public function sections(string $screen): array
    {
        $sections = [];

        foreach ((array) config('authman.user_sections', []) as $key => $value) {
            [$class, $screens] = is_int($key) ? [(string) $value, ['admin']] : [(string) $key, (array) $value];

            if (! in_array($screen, $screens, true)) {
                continue;
            }

            $section = app($class);

            if (! $section instanceof UserFormSection) {
                throw new InvalidArgumentException($class.' must implement '.UserFormSection::class.'.');
            }

            $sections[] = $section;
        }

        return $sections;
    }

    /**
     * Initial "fields" values for a screen.
     *
     * @return array<string, mixed>
     */
    public function values(string $screen, ?Model $user): array
    {
        $values = [];

        foreach ($this->fields($screen) as $key => $field) {
            $value = $user?->getAttribute($key);
            $values[$key] = match ($field['type']) {
                'switch' => (bool) $value,
                'multi-select' => array_values(array_map(self::scalar(...), (array) ($value ?? []))),
                'date' => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : self::scalar($value),
                default => self::scalar($value),
            };
        }

        return $values;
    }

    /**
     * Initial "extra" values for a screen.
     *
     * @return array<string, mixed>
     */
    public function extraValues(string $screen, ?Authenticatable $user): array
    {
        $values = [];

        foreach ($this->sections($screen) as $section) {
            $values = [...$values, ...$section->fill($user)];
        }

        return $values;
    }

    /**
     * @return array<string, mixed> rules keyed "fields.<key>" and "extra.<key>"
     */
    public function rules(string $screen, ?Authenticatable $user): array
    {
        $rules = [];

        foreach ($this->fields($screen) as $key => $field) {
            $rules['fields.'.$key] = $field['rules'];
        }

        foreach ($this->sections($screen) as $section) {
            foreach ($section->rules($user) as $key => $rule) {
                $rules['extra.'.$key] = $rule;
            }
        }

        return $rules;
    }

    /**
     * Validation attribute names, so errors say "Phone", not "fields.phone".
     *
     * @return array<string, string>
     */
    public function attributes(string $screen): array
    {
        $names = [];

        foreach ($this->fields($screen) as $key => $field) {
            $names['fields.'.$key] = $field['label'];
        }

        return $names;
    }

    /**
     * Save the screen's declared fields onto $user, then hand every section the "extra" values.
     * Call it inside the transaction that saves the user, so a failing section rolls it all back.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $extra
     */
    public function save(string $screen, Model&Authenticatable $user, array $fields, array $extra): void
    {
        $declared = $this->fields($screen);

        foreach (array_keys($declared) as $key) {
            $value = $fields[$key] ?? null;
            $user->setAttribute($key, $value === '' ? null : $value);
        }

        if ($declared !== []) {
            $user->save();
        }

        foreach ($this->sections($screen) as $section) {
            $section->save($user, $extra);
        }
    }

    /**
     * A stored value as the user list shows it.
     *
     * @param  array{type: string, options: list<array{value: string, label: string}>}  $field
     */
    public function display(array $field, mixed $value): string
    {
        $labels = array_column($field['options'], 'label', 'value');

        return match ($field['type']) {
            'switch' => $value ? Translate::line('authman::authman.field_yes') : Translate::line('authman::authman.field_no'),
            'select' => $labels[self::scalar($value)] ?? self::scalar($value),
            'multi-select' => implode(', ', array_map(static fn (mixed $item): string => $labels[self::scalar($item)] ?? self::scalar($item), (array) ($value ?? []))),
            'date' => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : self::scalar($value),
            default => self::scalar($value),
        };
    }

    /**
     * A stored value as a string: a backed enum (a host casting a column to an enum) gives its value.
     */
    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            $value === null => '',
            default => (string) $value,
        };
    }

    /**
     * @return array<string, array{label: string, type: string, rules: list<mixed>, options: list<array{value: string, label: string}>, on: list<string>, list: bool}>
     */
    private function all(): array
    {
        $fields = [];

        foreach ((array) config('authman.user_fields', []) as $key => $field) {
            $field = (array) $field;
            $type = (string) ($field['type'] ?? 'text');

            if (! in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException("authman.user_fields.{$key}: unknown type \"{$type}\".");
            }

            $options = [];

            foreach ((array) ($field['options'] ?? []) as $value => $label) {
                $options[] = ['value' => (string) $value, 'label' => __((string) $label)];
            }

            $fields[(string) $key] = [
                'label' => __((string) ($field['label'] ?? Str::headline((string) $key))),
                'type' => $type,
                'rules' => array_values((array) ($field['rules'] ?? ['nullable'])),
                'options' => $options,
                'on' => array_values(array_map('strval', (array) ($field['on'] ?? ['admin']))),
                'list' => (bool) ($field['list'] ?? false),
            ];
        }

        return $fields;
    }
}
