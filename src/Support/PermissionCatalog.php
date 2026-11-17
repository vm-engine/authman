<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Support\Str;

/**
 * The abilities shown on the role screen, from config('authman.permissions'):
 * group name => list of abilities, or ability => label. "webms.page.publish.update" is
 * resource "webms.page.publish", action "update".
 */
final class PermissionCatalog
{
    /** These columns come first, in this order; any other action follows alphabetically. */
    private const ACTION_ORDER = ['access', 'read', 'create', 'update', 'delete'];

    /**
     * @return list<array{ability: string, group: string, resource: string, action: string, label: string}>
     */
    public function entries(): array
    {
        $entries = [];

        foreach ((array) config('authman.permissions', []) as $group => $abilities) {
            foreach ((array) $abilities as $key => $value) {
                $ability = is_int($key) ? (string) $value : (string) $key;

                if ($ability === '') {
                    continue;
                }

                [$resource, $action] = self::split($ability);
                $entries[$ability] = [
                    'ability' => $ability,
                    'group' => (string) $group,
                    'resource' => $resource,
                    'action' => $action,
                    'label' => is_int($key) ? Str::headline($action).' · '.self::resourceLabel($resource) : (string) $value,
                ];
            }
        }

        return array_values($entries);
    }

    /**
     * @return list<array{name: string, slug: string, actions: list<string>, resources: list<array{key: string, label: string, abilities: array<string, string>}>}>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->entries() as $entry) {
            $slug = Str::slug($entry['group']);
            $groups[$slug] ??= ['name' => $entry['group'], 'slug' => $slug, 'actions' => [], 'resources' => []];
            $groups[$slug]['resources'][$entry['resource']] ??= ['key' => $entry['resource'], 'label' => self::resourceLabel($entry['resource']), 'abilities' => []];
            $groups[$slug]['resources'][$entry['resource']]['abilities'][$entry['action']] = $entry['ability'];
            $groups[$slug]['actions'][$entry['action']] = true;
        }

        return array_values(array_map(static fn (array $group): array => [
            'name' => $group['name'],
            'slug' => $group['slug'],
            'actions' => self::orderActions(array_keys($group['actions'])),
            'resources' => array_values($group['resources']),
        ], $groups));
    }

    /**
     * @return list<string>
     */
    public function abilities(): array
    {
        return array_column($this->entries(), 'ability');
    }

    public function label(string $ability): string
    {
        foreach ($this->entries() as $entry) {
            if ($entry['ability'] === $ability) {
                return $entry['label'];
            }
        }

        return $ability;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function split(string $ability): array
    {
        $dot = strrpos($ability, '.');

        return $dot === false ? [$ability, 'access'] : [substr($ability, 0, $dot), substr($ability, $dot + 1)];
    }

    public static function resourceLabel(string $resource): string
    {
        $segments = explode('.', $resource);
        array_shift($segments); // The package prefix: authman., webms., fm.

        return $segments === [] ? Translate::line('authman::authman.matrix_general') : Str::headline(implode(' ', $segments));
    }

    /**
     * @param  list<string>  $actions
     * @return list<string>
     */
    private static function orderActions(array $actions): array
    {
        usort($actions, static function (string $a, string $b): int {
            $rankA = array_search($a, self::ACTION_ORDER, true);
            $rankB = array_search($b, self::ACTION_ORDER, true);

            return [$rankA === false ? 99 : $rankA, $a] <=> [$rankB === false ? 99 : $rankB, $b];
        });

        return $actions;
    }
}
