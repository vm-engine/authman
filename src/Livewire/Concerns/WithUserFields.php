<?php

declare(strict_types=1);

namespace VmEngine\Authman\Livewire\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use VmEngine\Authman\Support\UserFields;

/**
 * Declared fields ("fields.<key>") and custom sections ("extra.<key>") on a user form.
 */
trait WithUserFields
{
    /** @var array<string, mixed> */
    public array $fields = [];

    /** @var array<string, mixed> */
    public array $extra = [];

    protected function fillUserFields(string $screen, ?Model $user): void
    {
        $userFields = app(UserFields::class);
        $this->fields = $userFields->values($screen, $user);
        $this->extra = $userFields->extraValues($screen, $user instanceof Authenticatable ? $user : null);
    }
}
