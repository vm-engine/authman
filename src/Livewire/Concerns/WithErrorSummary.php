<?php

declare(strict_types=1);

namespace VmEngine\Authman\Livewire\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Validation that tells the browser to scroll to the first invalid field, next to the
 * <x-authman::error-summary /> at the top of the form.
 */
trait WithErrorSummary
{
    /**
     * Validate; on failure the errors stay on the error bag and the form is told to scroll to the first one.
     *
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     */
    protected function validateOrFocus(array $rules, array $messages = [], array $attributes = []): bool
    {
        try {
            $this->validate($rules, $messages, $attributes);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->dispatch('authman-invalid');

            return false;
        }

        return true;
    }
}
