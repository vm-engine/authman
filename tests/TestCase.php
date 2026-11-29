<?php

declare(strict_types=1);

namespace VmEngine\Authman\Tests;

use Flux\FluxServiceProvider;
use HosseinHezami\PermissionManager\PermissionManagerServiceProvider;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Laravel\Fortify\Features;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\PasskeysServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\Concerns\WithLaravelMigrations;
use Orchestra\Testbench\TestCase as Orchestra;
use VmEngine\Authman\AuthmanServiceProvider;
use VmEngine\Authman\Tests\Fixtures\User;
use VmEngine\UiKit\UiKitServiceProvider;

abstract class TestCase extends Orchestra
{
    use WithLaravelMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Real web requests get $errors from ShareErrorsFromSession; Flux fields read it.
        View::share('errors', new ViewErrorBag);

        // Stand-ins for the host's starter-kit layouts (layouts::app / layouts::auth).
        View::addNamespace('layouts', __DIR__.'/Fixtures/views/layouts');
        Blade::anonymousComponentPath(__DIR__.'/Fixtures/views/layouts', 'layouts');

        // Test-only views (custom form sections and the like): fixtures::name.
        View::addNamespace('fixtures', __DIR__.'/Fixtures/views');
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            FluxServiceProvider::class,
            PasskeysServiceProvider::class,
            FortifyServiceProvider::class,
            PermissionManagerServiceProvider::class,
            UiKitServiceProvider::class,
            AuthmanServiceProvider::class,
        ];
    }

    /**
     * Config a host app ships in config/fortify.php: loaded before providers register,
     * like a real app (defineEnvironment() runs too late to see authman's register() override).
     */
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        // As in the starter kit; authman switches this limiter off (its lockout replaces it).
        $app['config']->set('fortify.limiters.login', 'login');
    }

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];
        $config->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $config->set('auth.providers.users.model', User::class);
        // Resolved by the permission manager's config at load time; Role::users() needs the fixture.
        $config->set('permission-manager.models.user', User::class);
        $config->set('mail.default', 'array');
        $config->set('fortify.views', true);
        $config->set('fortify.home', '/dashboard');
        $config->set('fortify.features', [
            Features::registration(),
            Features::resetPasswords(),
            Features::emailVerification(),
            Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
            Features::passkeys(['confirmPassword' => true]),
        ]);

        Passkeys::useUserModel(User::class);

        // defineDatabaseMigrations() isn't called under Pest; register the paths on the migrator.
        $app->afterResolving('migrator', function ($migrator): void {
            $migrator->path(dirname(__DIR__).'/vendor/laravel/fortify/database/migrations');
            $migrator->path(Passkeys::migrationPath());
        });
    }

    /**
     * @param  Router  $router
     */
    protected function defineRoutes($router): void
    {
        $router->middleware(['web', 'auth'])->get('dashboard', fn (): string => 'dashboard')->name('dashboard');
        $router->middleware(['web', 'auth'])->get('settings/appearance', fn (): string => 'appearance')->name('appearance.edit');
    }
}
