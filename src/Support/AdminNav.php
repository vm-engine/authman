<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * authman's admin screens for the host sidebar: only those the user may open and whose
 * route exists (the users screen arrives in plan 2b).
 */
final class AdminNav
{
    /**
     * @return list<array{label: string, route: string, icon: string, ability: string, active: string}>
     */
    public static function items(): array
    {
        return [
            ['label' => Translate::line('authman::authman.nav_users'), 'route' => 'authman.admin.users.index', 'icon' => 'users', 'ability' => 'authman.users.read', 'active' => 'authman.admin.users.*'],
            ['label' => Translate::line('authman::authman.nav_roles'), 'route' => 'authman.admin.roles.index', 'icon' => 'shield-check', 'ability' => 'authman.roles.read', 'active' => 'authman.admin.roles.*'],
            ['label' => Translate::line('authman::authman.nav_attempts'), 'route' => 'authman.admin.security.attempts', 'icon' => 'clock', 'ability' => 'authman.security.read', 'active' => 'authman.admin.security.attempts'],
            ['label' => Translate::line('authman::authman.nav_blocked'), 'route' => 'authman.admin.security.blocked', 'icon' => 'no-symbol', 'ability' => 'authman.security.read', 'active' => 'authman.admin.security.blocked'],
            ['label' => Translate::line('authman::authman.nav_activity'), 'route' => 'authman.admin.activity.index', 'icon' => 'document-text', 'ability' => 'authman.activity.read', 'active' => 'authman.admin.activity.*'],
        ];
    }

    /**
     * @return list<array{label: string, url: string, icon: string, current: bool}>
     */
    public static function visible(): array
    {
        $user = auth()->user();

        if ($user === null || ! Gate::forUser($user)->allows('authman.access')) {
            return [];
        }

        $visible = [];

        foreach (self::items() as $item) {
            if (! Route::has($item['route']) || ! Gate::forUser($user)->allows($item['ability'])) {
                continue;
            }

            $visible[] = [
                'label' => $item['label'],
                'url' => route($item['route']),
                'icon' => $item['icon'],
                'current' => request()->routeIs($item['active']),
            ];
        }

        return $visible;
    }
}
