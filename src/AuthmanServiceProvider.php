<?php

declare(strict_types=1);

namespace VmEngine\Authman;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;
use VmEngine\Authman\Console\AddMenuCommand;
use VmEngine\Authman\Console\GeoIpUpdateCommand;
use VmEngine\Authman\Console\InstallCommand;
use VmEngine\Authman\Console\SuperAdminCommand;
use VmEngine\Authman\Console\SyncPermissionsCommand;
use VmEngine\Authman\Console\UnblockCommand;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Contracts\CountryDatabase;
use VmEngine\Authman\Http\Middleware\EnsureAccountActive;
use VmEngine\Authman\Http\Middleware\GuardPasskeyLogin;
use VmEngine\Authman\Http\Middleware\HandleImpersonation;
use VmEngine\Authman\Http\Middleware\RequireOtp;
use VmEngine\Authman\Http\Middleware\RequirePasswordChange;
use VmEngine\Authman\Http\Middleware\RequireTwoFactorRefresh;
use VmEngine\Authman\Listeners\ActivitySubscriber;
use VmEngine\Authman\Listeners\RecordSuccessfulLogin;
use VmEngine\Authman\Listeners\RecordTwoFactorFailure;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Models\Passkey;
use VmEngine\Authman\Support\FortifyConfigurator;
use VmEngine\Authman\Support\MaxMindCountryDatabase;
use VmEngine\Authman\Support\ModelAuditor;

final class AuthmanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/authman.php', 'authman');

        // authman's account lock and IP block replace Fortify's per-minute login throttle;
        // left on, it answers with a bare 429 page before the lockout message can show.
        // Set here, in register(), so it applies before Fortify registers its routes.
        config(['fortify.limiters.login' => null]);

        $this->allowPermissionCacheValues();

        $this->app->singleton(CountryDatabase::class, static fn (): CountryDatabase => new MaxMindCountryDatabase((string) config('authman.geoip.database')));
    }

    /**
     * The permission manager caches permission lists as a Collection. Laravel 13 refuses to
     * unserialize objects unless cache.serializable_classes lists them, so on a database, file
     * or redis store every cache hit would come back broken. A host that already allows every
     * class (true, or the key unset) is left alone.
     */
    private function allowPermissionCacheValues(): void
    {
        $allowed = config('cache.serializable_classes');

        if ($allowed === false || is_array($allowed)) {
            config(['cache.serializable_classes' => array_values(array_unique([...($allowed ?: []), Collection::class]))]);
        }
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'authman');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'authman');

        Event::listen(Login::class, RecordSuccessfulLogin::class);
        Event::listen(TwoFactorAuthenticationFailed::class, RecordTwoFactorFailure::class);
        Event::subscribe(ActivitySubscriber::class);

        Passkeys::usePasskeyModel(Passkey::class);
        Passkeys::authorizeLoginUsing(
            static fn (Request $request, object $user): bool => $user instanceof AuthmanUser && $user->isActive(),
        );
        $router->pushMiddlewareToGroup('web', GuardPasskeyLogin::class);

        $router->aliasMiddleware('authman.otp', RequireOtp::class);

        foreach ([EnsureAccountActive::class, RequirePasswordChange::class, RequireTwoFactorRefresh::class, HandleImpersonation::class] as $middleware) {
            $router->pushMiddlewareToGroup('web', $middleware);
        }

        // Re-applied to Livewire update requests, using the page's original route.
        Livewire::addPersistentMiddleware([EnsureAccountActive::class, RequirePasswordChange::class, RequireTwoFactorRefresh::class, RequireOtp::class, HandleImpersonation::class]);

        // <x-authman::auth-header>, <x-authman::passkey-verify>, ...
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'authman');

        // <x-authman::name>: a class in View\Components wins, otherwise an anonymous view.
        Blade::componentNamespace('VmEngine\\Authman\\View\\Components', 'authman');

        // <livewire:authman::otp-challenge>, <livewire:authman::security>, ...
        Livewire::addNamespace('authman', viewPath: __DIR__.'/../resources/views/livewire');
        // Token guessing is hopeless (64 random characters), but the page shouldn't be hammered.
        RateLimiter::for('authman-invitation', static fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // One login field for email or username; password reset keeps fortify.email.
        config(['fortify.username' => 'login']);

        // After every provider has booted: authman's Fortify setup wins over the host's, and the
        // host's models and config are ready for the activity log.
        $this->app->booted(static function (): void {
            FortifyConfigurator::configure();
            ModelAuditor::observeConfigured();
        });

        // Runs only when the host runs the scheduler (cron `schedule:run`).
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            if (filled(config('authman.geoip.account_id')) && filled(config('authman.geoip.license_key'))) {
                $schedule->command('authman:geoip-update')->weekly();
            }

            if (is_numeric(config('authman.audit.retention_days'))) {
                $schedule->command('model:prune', ['--model' => [Activity::class, LoginAttempt::class]])->daily();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([AddMenuCommand::class, GeoIpUpdateCommand::class, InstallCommand::class, SuperAdminCommand::class, SyncPermissionsCommand::class, UnblockCommand::class]);
            $this->publishes([__DIR__.'/../config/authman.php' => config_path('authman.php')], 'authman-config');
            $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/authman')], 'authman-lang');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/authman')], 'authman-views');
        }
    }
}
