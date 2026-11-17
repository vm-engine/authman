<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use HosseinHezami\PermissionManager\Models\Permission;
use HosseinHezami\PermissionManager\Models\Role as BaseRole;

/**
 * What the role matrix reads and writes. Only catalog abilities are touched, so permissions
 * given some other way survive a save; inherited abilities are never stored on the child.
 *
 * ponytail: a parent's wildcard grant (e.g. "webms.*") isn't shown as inherited cells; expand
 * wildcards against the catalog if hosts start granting them.
 */
final class RolePermissions
{
    public function __construct(private readonly PermissionCatalog $catalog) {}

    /**
     * @return list<string>
     */
    public function granted(BaseRole $role): array
    {
        $own = $role->permissions()->pluck('route')->all();

        return array_values(array_intersect($this->catalog->abilities(), $own));
    }

    /**
     * Catalog abilities $parent holds, its own ancestors included.
     *
     * @return list<string>
     */
    public function inheritedFrom(?BaseRole $parent): array
    {
        if ($parent === null) {
            return [];
        }

        // getAllPermissionModels(), as the Gate uses: getAllPermissions() caches a Collection object,
        // which Laravel 13 won't unserialize (cache.serializable_classes), so a cache hit breaks it.
        $routes = $parent->getAllPermissionModels()->pluck('route')->all();

        return array_values(array_intersect($this->catalog->abilities(), $routes));
    }

    /**
     * @return list<string>
     */
    public function inherited(BaseRole $role): array
    {
        $inherited = [];

        foreach ($role->inherits()->get() as $parent) {
            if ($parent instanceof BaseRole) {
                $inherited = [...$inherited, ...$this->inheritedFrom($parent)];
            }
        }

        return array_values(array_unique($inherited));
    }

    /**
     * Catalog abilities with no permissions row yet (authman:sync-permissions not run).
     *
     * @return list<string>
     */
    public function unsynced(): array
    {
        $catalog = $this->catalog->abilities();

        return array_values(array_diff($catalog, Permission::query()->whereIn('route', $catalog)->pluck('route')->all()));
    }

    /**
     * @param  list<string>  $abilities
     */
    public function save(BaseRole $role, array $abilities): void
    {
        $catalog = $this->catalog->abilities();
        $wanted = array_diff(array_intersect($abilities, $catalog), $this->inherited($role));
        $ids = Permission::query()->whereIn('route', $catalog)->pluck('id', 'route');

        $role->permissions()->detach($ids->except($wanted)->values()->all());
        $role->permissions()->syncWithoutDetaching($ids->only($wanted)->values()->all());
        $role->forgetCachedPermissions();
    }
}
