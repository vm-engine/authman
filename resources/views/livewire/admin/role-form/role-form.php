<?php

use Flux\Flux;
use HosseinHezami\PermissionManager\Exceptions\CyclicRoleInheritanceException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Authman\Events\RoleCreated;
use VmEngine\Authman\Events\RoleUpdated;
use VmEngine\Authman\Livewire\Concerns\WithErrorSummary;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\PermissionCatalog;
use VmEngine\Authman\Support\RolePermissions;
use VmEngine\Authman\Support\UserGuard;
use VmEngine\Authman\Support\Users;

/**
 * <livewire:authman::admin.role-form />: create or edit a role and its permission matrix.
 */
new class extends Component
{
    use WithErrorSummary;

    /** Slug of the role being edited; null when creating. */
    #[Locked]
    public ?string $roleSlug = null;

    #[Locked]
    public bool $system = false;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    /** Slug of the parent role; '' for none. */
    public string $parent = '';

    /** @var list<string> */
    public array $permissions = [];

    public function mount(?Role $role = null): void
    {
        if ($role === null || ! $role->exists) {
            $this->authorize('authman.roles.create');

            return;
        }

        $this->authorize('authman.roles.read');
        $this->roleSlug = $role->slug;
        $this->system = $role->isSystem();
        $this->name = (string) $role->name;
        $this->slug = (string) $role->slug;
        $this->description = (string) $role->description;
        $this->parent = (string) $role->inherits()->value('slug');
        $this->permissions = app(RolePermissions::class)->granted($role);
    }

    public function updatedName(string $value): void
    {
        if ($this->roleSlug === null) {
            $this->slug = Str::slug($value);
        }
    }

    /**
     * @return list<array{name: string, slug: string, actions: list<string>, resources: list<array{key: string, label: string, abilities: array<string, string>}>}>
     */
    #[Computed]
    public function groups(): array
    {
        return app(PermissionCatalog::class)->groups();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function inheritedAbilities(): array
    {
        $parent = $this->parent === '' ? null : Role::query()->where('slug', $this->parent)->first();

        return app(RolePermissions::class)->inheritedFrom($parent);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function parentOptions(): array
    {
        return Role::query()
            ->when($this->roleSlug !== null, fn ($query) => $query->where('slug', '!=', $this->roleSlug))
            ->orderBy('name')
            ->get()
            ->reject(fn (Role $role): bool => $role->isSystem())
            ->map(fn (Role $role): array => ['value' => (string) $role->slug, 'label' => (string) $role->name])
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function unsynced(): array
    {
        return app(RolePermissions::class)->unsynced();
    }

    public function toggleRow(string $resource): void
    {
        foreach ($this->groups as $group) {
            foreach ($group['resources'] as $row) {
                if ($row['key'] === $resource) {
                    $this->toggle(array_values($row['abilities']));
                }
            }
        }
    }

    public function toggleGroup(string $slug): void
    {
        foreach ($this->groups as $group) {
            if ($group['slug'] === $slug) {
                $this->toggle(array_merge(...array_map(fn (array $row): array => array_values($row['abilities']), $group['resources'])));
            }
        }
    }

    /**
     * @param  list<string>  $abilities
     */
    private function toggle(array $abilities): void
    {
        $abilities = array_values(array_diff($abilities, $this->inheritedAbilities));
        $allOn = array_diff($abilities, $this->permissions) === [];

        $this->permissions = $allOn
            ? array_values(array_diff($this->permissions, $abilities))
            : array_values(array_unique([...$this->permissions, ...$abilities]));
    }

    public function save(): void
    {
        $role = $this->roleSlug === null ? null : Role::query()->where('slug', $this->roleSlug)->firstOrFail();
        $this->authorize($role === null ? 'authman.roles.create' : 'authman.roles.update');
        abort_if($role?->isSystem() ?? false, 403);

        $valid = $this->validateOrFocus([
            'name' => ['required', 'string', 'max:100'],
            'slug' => $role === null ? ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('roles', 'slug')] : [],
            'description' => ['nullable', 'string', 'max:500'],
            // Only what the dropdown offers: never a system role, never the role itself.
            'parent' => ['nullable', 'string', Rule::in(array_column($this->parentOptions, 'value'))],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);

        if (! $valid) {
            return;
        }

        if ($this->refusesUnheldAbilities($role)) {
            return;
        }

        $before = $role === null ? null : $this->snapshot($role);

        try {
            $role = DB::transaction(function () use ($role): Role {
                $role ??= Role::query()->create(['name' => $this->name, 'slug' => $this->slug]);
                $role->forceFill(['name' => $this->name, 'description' => $this->description !== '' ? $this->description : null])->save();
                $this->syncParent($role);
                app(RolePermissions::class)->save($role, $this->permissions);

                return $role;
            });
        } catch (CyclicRoleInheritanceException) {
            $this->addError('parent', __('authman::authman.role_cycle'));

            return;
        }

        if ($before === null) {
            RoleCreated::dispatch($role, $this->snapshot($role));
        } else {
            RoleUpdated::dispatch($role, $before, $this->snapshot($role));
        }

        Flux::toast(variant: 'success', text: __('authman::authman.role_saved'));

        if ($this->roleSlug === null) {
            $this->redirectRoute('authman.admin.roles.edit', ['role' => $role->slug], navigate: true);
        }
    }

    /**
     * Abilities this save would add, to the matrix or through a new parent, must be ones the
     * actor holds. Keeping or removing what the role already has is always allowed.
     */
    private function refusesUnheldAbilities(?Role $role): bool
    {
        $rolePermissions = app(RolePermissions::class);
        $guard = app(UserGuard::class);
        $actor = Users::actor();
        $parent = $this->parent === '' ? null : Role::query()->where('slug', $this->parent)->first();
        $newInherited = $rolePermissions->inheritedFrom($parent);

        $addedOwn = array_diff(
            array_intersect($this->permissions, app(PermissionCatalog::class)->abilities()),
            $newInherited,
            $role === null ? [] : $rolePermissions->granted($role),
        );
        $addedInherited = array_diff($newInherited, $role === null ? [] : $rolePermissions->inherited($role));

        foreach (['permissions' => $addedOwn, 'parent' => $addedInherited] as $field => $added) {
            $refusal = $guard->cannotGrant($actor, array_values($added));

            if ($refusal !== null) {
                $this->addError($field, __($refusal));

                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Role $role): array
    {
        return [
            'name' => $role->name,
            'description' => $role->description,
            'parent' => $role->inherits()->value('slug'),
            'permissions' => app(RolePermissions::class)->granted($role),
        ];
    }

    private function syncParent(Role $role): void
    {
        foreach ($role->inherits()->get() as $current) {
            if ($current->slug !== $this->parent) {
                $role->removeInheritance($current);
            }
        }

        if ($this->parent !== '' && ! $role->inherits()->where('slug', $this->parent)->exists()) {
            $role->inheritFrom($this->parent);
        }
    }

    public function render(): View
    {
        return $this->view()
            ->layout((string) config('authman.layouts.app'))
            ->title(__($this->roleSlug === null ? 'authman::authman.role_new' : 'authman::authman.role_edit'));
    }
};
