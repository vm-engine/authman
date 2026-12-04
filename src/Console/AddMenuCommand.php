<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console;

use Illuminate\Console\Command;

/**
 * Patches the host config/authman.php so the sidebar (<x-authman::admin-nav />) lists a package.
 */
final class AddMenuCommand extends Command
{
    protected $signature = 'authman:add-menu {component : Blade component of a package nav group, e.g. webms::admin-sidebar}';

    protected $description = 'Add a package nav component to the authman sidebar menu in config/authman.php';

    public function handle(): int
    {
        $component = (string) $this->argument('component');
        $entry = "['component' => '{$component}']";
        $path = config_path('authman.php');

        if (preg_match('/^[a-z0-9_-]+::[a-z0-9_.-]+$/i', $component) !== 1 || ! is_file($path)) {
            $this->error('Give a namespaced component (vendor::name) and publish config/authman.php first.');

            return self::FAILURE;
        }

        $source = (string) file_get_contents($path);

        if (str_contains($source, $entry)) {
            $this->info("config/authman.php already lists {$component}.");

            return self::SUCCESS;
        }

        $patched = self::patch($source, $entry);

        if ($patched === null) {
            $this->error("Could not patch config/authman.php; add {$entry} to 'nav' => ['items'] by hand.");

            return self::FAILURE;
        }

        file_put_contents($path, $patched);
        $this->info("Added {$component} to the authman menu in config/authman.php.");

        return self::SUCCESS;
    }

    /**
     * The patched config source, or null when it has no `return [` to anchor on. A config
     * without a nav section first gets authman's default one (copied from the package config).
     */
    public static function patch(string $source, string $entry): ?string
    {
        if (! str_contains($source, "'nav'")) {
            preg_match("/^    'nav' => \[.*?\R    \],\R/ms", (string) file_get_contents(__DIR__.'/../../config/authman.php'), $block);
            $source = preg_replace('/^return \[\R/m', "return [\n\n".($block[0] ?? "    'nav' => [\n        'items' => [\n        ],\n    ],\n"), $source, 1, $count);

            if ($count !== 1) {
                return null;
            }
        }

        $patched = preg_replace("/('nav'\s*=>\s*\[\s*'items'\s*=>\s*\[)/", "$1\n            {$entry},", $source, 1);

        // A nav block of another shape leaves the source untouched: report that instead of "added".
        return is_string($patched) && str_contains($patched, $entry) ? $patched : null;
    }
}
