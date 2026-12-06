<?php

declare(strict_types=1);

namespace VmEngine\Authman\Livewire\Concerns;

/**
 * Tells a list's filter bar whether any filter is applied, judged by the component's
 * `rememberedParams()` (the properties that make up its search and filters).
 */
trait HasActiveFilters
{
    public function hasActiveFilters(): bool
    {
        foreach ($this->rememberedParams() as $property) {
            $value = $this->{$property};

            $value = is_array($value)
                ? array_filter($value, static fn (mixed $item): bool => ! in_array($item, ['', null, false, []], true))
                : $value;

            if (! in_array($value, ['', null, false, []], true)) {
                return true;
            }
        }

        return false;
    }
}
