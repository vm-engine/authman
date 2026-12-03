<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use VmEngine\Authman\Http\Controllers\StopImpersonationController;
use VmEngine\Authman\Http\Controllers\VerifyEmailChangeController;

Route::middleware(config('authman.routes.middleware', ['web']))->group(function (): void {
    $guard = (string) config('fortify.guard', 'web');

    Route::middleware('guest:'.$guard)->group(function (): void {
        Route::livewire('otp-challenge', 'authman::otp-challenge')->name('authman.otp');
        Route::livewire('invitation/{token}', 'authman::invitation')
            ->middleware('throttle:authman-invitation')
            ->name('authman.invitation');
    });

    Route::middleware('auth:'.$guard)->group(function (): void {
        Route::livewire('password/change', 'authman::password-change')->name('authman.password.change');
        Route::livewire('verify-identity', 'authman::verify-identity')->name('authman.verify-identity');
        Route::livewire((string) config('authman.routes.profile_path', 'settings/profile'), 'authman::profile')->name('profile.edit');
        Route::livewire((string) config('authman.routes.security_path', 'settings/security'), 'authman::security')
            ->middleware(['verified', 'password.confirm'])
            ->name('security.edit');
        Route::livewire((string) config('authman.routes.activity_path', 'settings/activity'), 'authman::account-activity')->name('authman.account-activity');
        Route::post('impersonation/stop', StopImpersonationController::class)->name('authman.impersonation.stop');
        Route::get('email/change/{id}/{hash}', VerifyEmailChangeController::class)
            ->middleware('signed')
            ->name('authman.email-change.verify');
    });
});

Route::middleware([...(array) config('authman.routes.admin_middleware', ['web', 'auth', 'verified']), 'can:authman.access'])
    ->prefix((string) config('authman.routes.admin_prefix', 'admin/auth'))
    ->name('authman.admin.')
    ->group(function (): void {
        Route::livewire('users', 'authman::admin.users')->name('users.index');
        Route::livewire('users/create', 'authman::admin.user-form')->name('users.create');
        Route::livewire('users/{user}/edit', 'authman::admin.user-form')->name('users.edit');
        Route::livewire('users/{user}/permissions', 'authman::admin.user-permissions')->name('users.permissions');
        Route::livewire('roles', 'authman::admin.roles')->name('roles.index');
        Route::livewire('roles/create', 'authman::admin.role-form')->name('roles.create');
        Route::livewire('roles/{role:slug}/edit', 'authman::admin.role-form')->name('roles.edit');
        Route::livewire('security/attempts', 'authman::admin.sign-in-attempts')->name('security.attempts');
        Route::livewire('security/blocked', 'authman::admin.blocked-access')->name('security.blocked');
        Route::livewire('activity', 'authman::admin.activity')->name('activity.index');
    });
