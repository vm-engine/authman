<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Support\Facades\Gate;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Models\Role;

/**
 * What one admin may do to another user. These checks run inside the actions, not in a
 * policy: super admins pass every Gate check, yet even they mustn't delete themselves or the
 * last super admin. Each method returns a translation key for the refusal, or null.
 */
final class UserGuard
{
    public function superAdminSlug(): string
    {
        return (string) config('permission-manager.super_admin.role_slug', 'super-admin');
    }

    /**
     * Only super admins may edit or delete a super admin, or anyone who can open the access
     * admin, or change their permissions. Otherwise an admin could set a stronger admin's
     * password or email and sign in as them.
     */
    public function cannotManage(AuthmanUser $actor, AuthmanUser $target): ?string
    {
        return match (true) {
            $actor->isSuperAdmin() => null,
            $target->isSuperAdmin() => 'authman::authman.user_refused_super_admin',
            Gate::forUser($target)->allows('authman.access') => 'authman::authman.user_refused_admin',
            default => null,
        };
    }

    /**
     * Deleting or deactivating: never yourself, never the last active super admin.
     */
    public function cannotRemove(AuthmanUser $actor, AuthmanUser $target): ?string
    {
        return match (true) {
            $this->same($actor, $target) => 'authman::authman.user_refused_self',
            $this->isLastSuperAdmin($target) => 'authman::authman.user_refused_last_super_admin',
            default => $this->cannotManage($actor, $target),
        };
    }

    public function cannotEditPermissions(AuthmanUser $actor, AuthmanUser $target): ?string
    {
        return $this->same($actor, $target) ? 'authman::authman.user_refused_self_permissions' : $this->cannotManage($actor, $target);
    }

    /**
     * @param  list<string>  $current  role slugs $target holds now ([] when creating)
     * @param  list<string>  $wanted
     */
    public function cannotChangeRoles(AuthmanUser $actor, ?AuthmanUser $target, array $current, array $wanted): ?string
    {
        $added = array_diff($wanted, $current);
        $removed = array_diff($current, $wanted);

        if ($added === [] && $removed === []) {
            return null;
        }

        if (! Gate::forUser($actor)->allows('authman.roles.update')) {
            return 'authman::authman.user_refused_roles';
        }

        $slug = $this->superAdminSlug();

        if ((in_array($slug, $added, true) || in_array($slug, $removed, true)) && ! $actor->isSuperAdmin()) {
            return 'authman::authman.user_refused_super_admin_role';
        }

        if ($target !== null && in_array($slug, $removed, true) && $this->isLastSuperAdmin($target)) {
            return 'authman::authman.user_refused_last_super_admin';
        }

        $addedAbilities = [];

        foreach (Role::query()->whereIn('slug', $added)->get() as $role) {
            $addedAbilities = [...$addedAbilities, ...app(RolePermissions::class)->inheritedFrom($role)];
        }

        return $this->cannotGrant($actor, $addedAbilities);
    }

    /**
     * Only abilities the actor holds may be handed out (a role's matrix or parent, a role given
     * to a user, a per-user allow); otherwise a delegated admin could mint powers they were never
     * given. Super admins hold everything.
     *
     * @param  list<string>  $abilities
     */
    public function cannotGrant(AuthmanUser $actor, array $abilities): ?string
    {
        if ($actor->isSuperAdmin()) {
            return null;
        }

        $gate = Gate::forUser($actor);

        foreach (array_unique($abilities) as $ability) {
            if (! $gate->allows($ability)) {
                return 'authman::authman.refused_grant_unheld';
            }
        }

        return null;
    }

    public function isLastSuperAdmin(AuthmanUser $user): bool
    {
        if (! $user->isSuperAdmin()) {
            return false;
        }

        $slug = $this->superAdminSlug();

        return Users::query()
            ->whereKeyNot($user->getAuthIdentifier())
            ->where('status', AccountStatus::Active->value)
            ->whereHas('roles', fn ($query) => $query->where('slug', $slug))
            ->doesntExist();
    }

    public function same(AuthmanUser $a, AuthmanUser $b): bool
    {
        return (string) $a->getAuthIdentifier() === (string) $b->getAuthIdentifier();
    }
}
