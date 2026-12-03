<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use HosseinHezami\PermissionManager\Models\Permission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\UserPermissionsChanged;
use VmEngine\Authman\Models\Role;

/**
 * A user's own allow/deny on catalog abilities (the permission manager's user_permissions,
 * which can() reads: a user's deny beats everything, expired rows are ignored), next to what
 * their roles grant. Only catalog abilities are touched.
 */
final class UserPermissions
{
    public function __construct(private readonly PermissionCatalog $catalog) {}

    /**
     * Catalog abilities the user's roles grant, inherited ones included.
     *
     * @return list<string>
     */
    public function fromRoles(Model $user): array
    {
        $routes = [];

        foreach (Role::query()->whereHas('users', fn ($query) => $query->whereKey($user->getKey()))->get() as $role) {
            $routes = [...$routes, ...$role->getAllPermissionModels()->pluck('route')->all()];
        }

        return array_values(array_intersect($this->catalog->abilities(), $routes));
    }

    /**
     * Current overrides on catalog abilities, expired ones left out.
     *
     * @return list<array{ability: string, effect: string, expires_at: string}>
     */
    public function overrides(Model $user): array
    {
        $rows = DB::table($this->userPermissionsTable().' as granted')
            ->join($this->permissionsTable().' as permission', 'permission.id', '=', 'granted.permission_id')
            ->where('granted.user_id', $user->getKey())
            ->whereNull('granted.team_id')
            ->whereIn('permission.route', $this->catalog->abilities())
            ->where(fn ($query) => $query->whereNull('granted.expires_at')->orWhere('granted.expires_at', '>', now()))
            ->orderBy('permission.route')
            ->get(['permission.route', 'granted.effect', 'granted.expires_at'])
            ->map(fn (stdClass $row): array => [
                'ability' => (string) $row->route,
                'effect' => $row->effect === 'deny' ? 'deny' : 'allow',
                'expires_at' => $row->expires_at === null ? '' : Carbon::parse((string) $row->expires_at)->toDateString(),
            ])
            ->all();

        return array_values($rows);
    }

    /**
     * Replace the user's catalog overrides. An expiry date runs to the end of that day.
     *
     * @param  list<array{ability: string, effect: string, expires_at: string}>  $overrides
     */
    public function save(Model $user, array $overrides): void
    {
        $before = $this->overrides($user);
        $ids = Permission::query()->whereIn('route', $this->catalog->abilities())->pluck('id', 'route');
        $rows = [];

        foreach ($overrides as $override) {
            if (! $ids->has($override['ability']) || ! in_array($override['effect'], ['allow', 'deny'], true)) {
                continue;
            }

            $rows[$override['ability']] = [
                'user_id' => $user->getKey(),
                'permission_id' => $ids[$override['ability']],
                'effect' => $override['effect'],
                'expires_at' => $override['expires_at'] === '' ? null : Carbon::parse($override['expires_at'])->endOfDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($user, $ids, $rows): void {
            DB::table($this->userPermissionsTable())
                ->where('user_id', $user->getKey())
                ->whereNull('team_id')
                ->whereIn('permission_id', $ids->values()->all())
                ->delete();

            if ($rows !== []) {
                DB::table($this->userPermissionsTable())->insert(array_values($rows));
            }
        });

        if (method_exists($user, 'forgetCachedPermissions')) {
            $user->forgetCachedPermissions();
        }

        $old = self::summary($before);
        $new = self::summary($this->overrides($user));

        if ($user instanceof AuthmanUser && $old !== $new) {
            UserPermissionsChanged::dispatch($user, $old, $new);
        }
    }

    /**
     * @param  list<array{ability: string, effect: string, expires_at: string}>  $overrides
     * @return array<string, string>
     */
    private static function summary(array $overrides): array
    {
        $summary = [];

        foreach ($overrides as $override) {
            $summary[$override['ability']] = $override['effect'].($override['expires_at'] === '' ? '' : ' until '.$override['expires_at']);
        }

        return $summary;
    }

    private function userPermissionsTable(): string
    {
        return (string) config('permission-manager.tables.user_permissions', 'user_permissions');
    }

    private function permissionsTable(): string
    {
        return (string) config('permission-manager.tables.permissions', 'permissions');
    }
}
