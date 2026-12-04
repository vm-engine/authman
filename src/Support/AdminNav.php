<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * The sidebar menu, read from config('authman.nav.items'): links (label, route, icon, ability,
 * active) and package nav groups (['component' => 'vendor::name']).
 */
final class AdminNav
{
    /**
     * @return list<array{label?: string, url?: string, icon?: string, current?: bool, component?: string}>
     */
    public static function visible(): array
    {
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        $visible = [];

        foreach ((array) config('authman.nav.items', []) as $item) {
            if (isset($item['component'])) {
                // ponytail: assumes the package keeps its nav at <ns>::components.<name>
                if (view()->exists(str_replace('::', '::components.', $item['component']))) {
                    $visible[] = ['component' => $item['component']];
                }

                continue;
            }

            if (! Route::has($item['route']) || ! Gate::forUser($user)->check((array) $item['ability'])) {
                continue;
            }

            $visible[] = [
                'label' => Translate::line($item['label']),
                'url' => route($item['route']),
                'icon' => $item['icon'],
                'current' => request()->routeIs($item['active'] ?? $item['route']),
            ];
        }

        return $visible;
    }
}
