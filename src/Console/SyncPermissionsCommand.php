<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console;

use HosseinHezami\PermissionManager\Models\Permission;
use HosseinHezami\PermissionManager\Models\PermissionGroup;
use Illuminate\Console\Command;
use VmEngine\Authman\Support\PermissionCatalog;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'authman:sync-permissions {--prune : Remove permissions this command created that are no longer declared}';

    protected $description = 'Write the permission catalog (config authman.permissions) to the permission manager';

    public function handle(PermissionCatalog $catalog): int
    {
        $declared = [];

        foreach ($catalog->groups() as $order => $group) {
            $groupModel = PermissionGroup::query()->updateOrCreate(['slug' => $group['slug']], ['name' => $group['name'], 'sort_order' => $order]);

            foreach ($group['resources'] as $resource) {
                foreach ($resource['abilities'] as $action => $ability) {
                    $declared[] = $ability;
                    $permission = Permission::query()->firstOrNew(['route' => $ability]);
                    $permission->fill([
                        'name' => $catalog->label($ability),
                        'resource' => $resource['key'],
                        'action' => $action,
                        'group_id' => $groupModel->getKey(),
                    ]);

                    if (! $permission->exists) {
                        $permission->setAttribute('metadata', ['source' => 'authman']);
                    }

                    $permission->save();
                }
            }
        }

        $this->info(count($declared).' permissions synced.');

        if ($this->option('prune')) {
            $stale = Permission::query()
                ->where('is_system', false)
                ->whereNotIn('route', $declared)
                ->get()
                ->filter(static fn (Permission $permission): bool => ($permission->getAttribute('metadata')['source'] ?? null) === 'authman');

            $stale->each->delete();
            $this->info($stale->count().' stale permissions removed.');
        }

        return self::SUCCESS;
    }
}
