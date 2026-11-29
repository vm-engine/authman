<?php

declare(strict_types=1);
use VmEngine\FileManager\Enums\FmAction;
use VmEngine\WebMS\Support\Abilities;

return [

    /*
    | Host layouts. 'guest' wraps the Fortify screens (as a Blade component) and the
    | OTP / password-change pages; 'app' wraps profile, security and verify-identity.
    | Defaults match the Laravel Livewire starter kit.
    */
    'layouts' => [
        'guest' => 'layouts::auth',
        'app' => 'layouts::app',
    ],

    /* Log in with email or username. Off: email only (the field is still named "login"). */
    'username' => [
        'enabled' => true,
    ],

    /*
    | Account lockout after max_attempts wrong passwords (for `minutes`), and IP block after
    | ip_max_attempts failures from one IP across all accounts (for `ip_minutes`). Failures
    | where the password was right (inactive account) never count.
    */
    'lockout' => [
        'max_attempts' => 5,
        'minutes' => 15,
        'ip_max_attempts' => 20,
        'ip_minutes' => 60,
    ],

    /* Global password expiry in days (null = never). users.password_expiry_days overrides it. */
    'password' => [
        'expiry_days' => null,
    ],

    /*
    | Emailed one-time codes as a second login step, for users who enabled it or hold one of
    | required_roles, unless they use an authenticator app. Passkey logins skip it.
    */
    'email_otp' => [
        'enabled' => true,
        'required_roles' => ['super-admin'],
        'expiry_minutes' => 10,
        'resend_seconds' => 60,
        'max_attempts' => 5,
    ],

    /*
    | Remember-me sessions must pass a second factor again after this many hours (null = off).
    | super_admin_refresh_hours overrides it for super admins (null = same as refresh_hours).
    */
    'two_factor' => [
        'refresh_hours' => null,
        'super_admin_refresh_hours' => null,
    ],

    /* How long a verify-identity check keeps sensitive actions (authman.otp middleware) open. */
    'otp_protect' => [
        'remember_minutes' => 15,
    ],

    /* reCAPTCHA v2 checkbox on login and registration. */
    'recaptcha' => [
        'enabled' => env('AUTHMAN_RECAPTCHA', false),
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
    ],

    'avatar' => [
        'disk' => 'public',
        'directory' => 'avatars',
        'max_kb' => 2048,
        'max_dimension' => 1024,
    ],

    'email_change' => [
        'expiry_minutes' => 60,
    ],

    /* Extra links in the profile/security side navigation, shown when the route exists. */
    'profile' => [
        'extra_links' => [
            ['label' => 'Appearance', 'route' => 'appearance.edit'],
        ],
    ],

    'routes' => [
        'middleware' => ['web'],
        'profile_path' => 'settings/profile',
        'security_path' => 'settings/security',
        'admin_prefix' => 'admin/auth',
        'admin_middleware' => ['web', 'auth', 'verified'],
    ],

    /* Vite entry that defines window.Passkeys (@laravel/passkeys); the starter kit ships it. */
    'passkeys' => [
        'vite_entry' => 'resources/js/passkeys.js',
    ],

    /*
    | The permission catalog: what the role screen lists and `authman:sync-permissions`
    | writes to the permission manager. Group name => abilities (a list, or ability =>
    | label). Packages that may not be installed are guarded with class_exists(); they
    | only check Laravel Gate abilities and know nothing about authman.
    */
    'permissions' => [
        'Access' => [
            'authman.access' => 'Open the access admin',
            'authman.users.read', 'authman.users.create', 'authman.users.update', 'authman.users.delete',
            'authman.users.force_delete', 'authman.users.permissions', 'authman.users.impersonate',
            'authman.roles.read', 'authman.roles.create', 'authman.roles.update', 'authman.roles.delete',
            'authman.security.read', 'authman.security.update',
        ],
        'WebMS' => class_exists(Abilities::class)
            ? Abilities::ALL
            : [],
        'File manager' => class_exists(FmAction::class)
            ? ['fm.manage', ...array_map(static fn (string $action): string => 'fm.'.$action, FmAction::values())]
            : [],
    ],

    /*
    | Extra user data, saved onto your user model (add the columns, and an array cast for
    | multi-select, in your app). 'on': the admin user form ('admin', the default) and/or the
    | profile page ('profile'). Types: text, textarea, email, number, select, multi-select,
    | date, switch. 'list' => true adds a column and filter on the admin user list.
    |
    | 'phone' => ['label' => 'Phone', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:30'], 'on' => ['admin', 'profile']],
    | 'department' => ['type' => 'select', 'options' => ['it' => 'IT', 'hr' => 'HR'], 'rules' => ['nullable', 'in:it,hr'], 'list' => true],
    */
    'user_fields' => [],

    /*
    | Custom form sections for data a users column can't hold: classes implementing
    | VmEngine\Authman\Contracts\UserFormSection. A plain class shows on the admin form;
    | Section::class => ['admin', 'profile'] also shows it on the profile page.
    */
    'user_sections' => [],

    'invitations' => [
        'expiry_hours' => 48,
    ],

    /* Pages that refuse while an admin is signed in as someone else (route names, * allowed). */
    'impersonation' => [
        'blocked_routes' => [
            'profile.edit', 'security.edit', 'authman.password.change', 'authman.verify-identity',
            'authman.email-change.verify', 'authman.admin.*',
            'user-password.update', 'user-profile-information.update', 'two-factor.*', 'passkey.*',
        ],
    ],

];
