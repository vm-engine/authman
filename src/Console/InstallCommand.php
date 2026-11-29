<?php

declare(strict_types=1);

namespace VmEngine\Authman\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use VmEngine\Authman\Console\Patchers\SettingsRoutesPatcher;
use VmEngine\Authman\Console\Patchers\UserModelPatcher;

final class InstallCommand extends Command
{
    protected $signature = 'authman:install {--force : Apply every step without asking}';

    protected $description = 'Wire authman into a Laravel Livewire starter-kit app';

    public function handle(): int
    {
        $this->publishConfig();
        $this->patchUserModel();
        $this->patchSoftDeletes();
        $this->patchSettingsRoutes();
        $this->patchLayouts(['views/layouts/app/sidebar.blade.php', 'views/layouts/app/header.blade.php', 'views/layouts/app.blade.php'], ['<flux:toast />', '<x-ui::confirm-dialog />', '<x-authman::impersonation-banner />']);
        $this->patchSidebar();
        $this->patchLayouts(['views/layouts/auth/simple.blade.php', 'views/layouts/auth/card.blade.php', 'views/layouts/auth/split.blade.php', 'views/layouts/auth.blade.php'], ['<flux:toast />']);
        $this->patchStylesheet();

        $this->newLine();
        $this->info('Next: php artisan migrate, php artisan authman:sync-permissions, php artisan authman:super-admin you@example.com, then npm run build.');

        return self::SUCCESS;
    }

    private function confirmStep(string $question): bool
    {
        return (bool) $this->option('force') || $this->confirm($question, true);
    }

    private function publishConfig(): void
    {
        if (is_file(config_path('authman.php'))) {
            return;
        }

        // A plain copy rather than vendor:publish, so it always lands in the current config_path().
        if ($this->confirmStep('Publish config/authman.php?')) {
            copy(dirname(__DIR__, 2).'/config/authman.php', config_path('authman.php'));
            $this->info('Published config/authman.php.');
        }
    }

    private function patchUserModel(): void
    {
        $path = app_path('Models/User.php');

        if (! is_file($path)) {
            $this->warn('app/Models/User.php not found: add HasAuthman, PermissionTrait and "implements AuthmanUser" to your user model.');

            return;
        }

        $source = (string) file_get_contents($path);

        if (str_contains($source, 'Spatie\\Permission\\Traits\\HasRoles')) {
            $this->warn('app/Models/User.php uses Spatie\'s HasRoles, which clashes with the permission manager (same tables and method names). Remove it and spatie/laravel-permission first.');
        }

        $patched = UserModelPatcher::patch($source);

        if ($patched === null) {
            $this->warn('Could not edit app/Models/User.php safely: add HasAuthman, PermissionTrait and "implements AuthmanUser" by hand.');

            return;
        }

        if ($patched !== $source && $this->confirmStep('Add HasAuthman, PermissionTrait and AuthmanUser to app/Models/User.php?')) {
            file_put_contents($path, $patched);
            $this->info('Updated app/Models/User.php.');
        }
    }

    private function patchSoftDeletes(): void
    {
        $path = app_path('Models/User.php');

        if (! is_file($path)) {
            return;
        }

        $source = (string) file_get_contents($path);

        // patchUserModel() was declined or couldn't run, and has already said so.
        if (! str_contains($source, 'HasAuthman')) {
            return;
        }

        $patched = UserModelPatcher::addSoftDeletes($source);

        if ($patched === null) {
            $this->warn('Could not add SoftDeletes to app/Models/User.php: add it by hand to get the user trash (restore, permanent delete).');

            return;
        }

        if ($patched !== $source && $this->confirmStep('Add SoftDeletes to app/Models/User.php, so deleted users go to a trash you can restore from?')) {
            file_put_contents($path, $patched);
            $this->info('Updated app/Models/User.php.');
        }
    }

    private function patchSettingsRoutes(): void
    {
        $path = base_path('routes/settings.php');

        if (! is_file($path)) {
            return;
        }

        $source = (string) file_get_contents($path);
        $patched = SettingsRoutesPatcher::patch($source);

        if ($patched !== $source && $this->confirmStep('Remove the starter kit\'s profile.edit and security.edit routes from routes/settings.php (authman serves them)?')) {
            file_put_contents($path, $patched);
            $this->info('Updated routes/settings.php.');
        }
    }

    /**
     * Insert the missing tags before @fluxScripts in every candidate layout that has it.
     *
     * @param  list<string>  $candidates  paths under resources/
     * @param  list<string>  $tags
     */
    private function patchLayouts(array $candidates, array $tags): void
    {
        foreach ($candidates as $relative) {
            $path = resource_path($relative);

            if (! is_file($path)) {
                continue;
            }

            $source = (string) file_get_contents($path);
            $missing = array_values(array_filter($tags, static fn (string $tag): bool => ! str_contains($source, (string) strtok($tag, ' '))));

            if (! str_contains($source, '@fluxScripts') || $missing === []) {
                continue;
            }

            if (! $this->confirmStep('Add '.implode(' and ', $missing).' to resources/'.$relative.'?')) {
                continue;
            }

            $indent = preg_match('/^([ \t]*)@fluxScripts/m', $source, $match) === 1 ? $match[1] : '';
            file_put_contents($path, Str::replaceFirst('@fluxScripts', implode("\n".$indent, $missing)."\n".$indent.'@fluxScripts', $source));
            $this->info('Updated resources/'.$relative.'.');
        }
    }

    private function patchSidebar(): void
    {
        $path = resource_path('views/layouts/app/sidebar.blade.php');

        if (! is_file($path)) {
            return;
        }

        $source = (string) file_get_contents($path);

        if (str_contains($source, '<x-authman::admin-nav') || ! str_contains($source, '</flux:sidebar.group>')) {
            return;
        }

        if ($this->confirmStep('Add the access admin links to resources/views/layouts/app/sidebar.blade.php?')) {
            $indent = preg_match('/^([ \t]*)<\/flux:sidebar\.group>/m', $source, $match) === 1 ? $match[1] : '';
            file_put_contents($path, Str::replaceFirst('</flux:sidebar.group>', "</flux:sidebar.group>\n\n".$indent.'<x-authman::admin-nav />', $source));
            $this->info('Updated resources/views/layouts/app/sidebar.blade.php.');
        }
    }

    private function patchStylesheet(): void
    {
        $path = resource_path('css/app.css');

        if (! is_file($path)) {
            return;
        }

        $source = (string) file_get_contents($path);
        $imports = [];

        if (! str_contains($source, 'ui-kit/resources/css/ui-kit.css')) {
            $imports[] = "@import '../../vendor/vm-engine/ui-kit/resources/css/ui-kit.css';";
        }

        if (! str_contains($source, 'authman/resources/css/authman.css')) {
            $imports[] = "@import '../../vendor/vm-engine/authman/resources/css/authman.css';";
        }

        if ($imports === [] || ! $this->confirmStep('Add the ui-kit and authman stylesheets to resources/css/app.css?')) {
            return;
        }

        if (preg_match_all('/^@import[^\n]*$/m', $source, $existing, PREG_OFFSET_CAPTURE) > 0) {
            $last = $existing[0][count($existing[0]) - 1];
            $at = $last[1] + strlen($last[0]);
            $source = substr($source, 0, $at)."\n".implode("\n", $imports).substr($source, $at);
        } else {
            $source = implode("\n", $imports)."\n".$source;
        }

        file_put_contents($path, $source);
        $this->info('Updated resources/css/app.css.');
    }
}
