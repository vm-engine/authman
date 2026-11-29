<?php

declare(strict_types=1);

namespace VmEngine\Authman\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A host-provided block on authman's user forms, for data a users column can't hold.
 * Register it in config('authman.user_sections'). Keys are shared by all sections.
 */
interface UserFormSection
{
    /**
     * A Blade view rendered inside authman's form; bind inputs to wire:model="extra.<key>".
     */
    public function view(): string;

    /**
     * Validation rules for your keys, without the "extra." prefix. $user is null when creating.
     *
     * @return array<string, mixed>
     */
    public function rules(?Authenticatable $user): array;

    /**
     * Initial values for your keys. $user is null when creating.
     *
     * @return array<string, mixed>
     */
    public function fill(?Authenticatable $user): array;

    /**
     * Persist your keys. Runs inside the transaction that saves the user.
     *
     * @param  array<string, mixed>  $data  all "extra" values
     */
    public function save(Authenticatable $user, array $data): void;
}
