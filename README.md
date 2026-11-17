# vm-engine/authman

Authentication and account security for Laravel apps built on **Fortify** and **free Flux**: login by email or username, account lockout and IP blocking, email one-time codes, passkeys, password expiry and forced changes, a second-factor refresh for remember-me sessions, and profile/security screens. Roles and permissions come from [hosseinhezami/laravel-permission-manager](https://github.com/hosseinhezami/laravel-permission-manager).

authman owns the auth screens: it configures Fortify after every provider has booted, so the host's own `FortifyServiceProvider` needs no edits.

## Requirements

- PHP 8.3+, Laravel 13, Livewire 4, Flux (free) 2.20+, Fortify 1.41+ (with laravel/passkeys)
- `vm-engine/ui-kit` ^0.1 and `vm-engine/wire-util` ^0.1
- **Not** spatie/laravel-permission: it uses the same `roles`/`permissions` tables and `hasRole()`/`assignRole()` names as the permission manager.

## Installation

```bash
composer require vm-engine/authman
php artisan authman:install          # asks before each change; --force applies all
php artisan migrate
php artisan authman:sync-permissions   # also on every deploy
php artisan authman:super-admin you@example.com
npm run build
```

`authman:install`, on a Livewire starter-kit app:

1. Publishes `config/authman.php`.
2. Adds `HasAuthman`, `PermissionTrait` and `implements AuthmanUser` to `App\Models\User`. It warns if Spatie's `HasRoles` is there.
3. Removes the starter kit's `profile.edit` and `security.edit` routes from `routes/settings.php`. authman serves both under the same names and paths (`settings/profile`, `settings/security`).
4. Adds `<flux:toast />` and `<x-ui::confirm-dialog />` before `@fluxScripts` in your layouts.
5. Imports the ui-kit and authman stylesheets in `resources/css/app.css`, so Tailwind sees their classes.
6. Adds `<x-authman::admin-nav />` after the first `flux:sidebar.group` in `resources/views/layouts/app/sidebar.blade.php`.

Passkey screens load `config('authman.passkeys.vite_entry')` (default `resources/js/passkeys.js`, shipped by the starter kit, from npm `@laravel/passkeys`).

## Configuration

| Key | Default | |
|---|---|---|
| `layouts.guest` / `layouts.app` | `layouts::auth` / `layouts::app` | Host layouts for guest and signed-in screens |
| `username.enabled` | `true` | Log in with email or username |
| `lockout.max_attempts` / `minutes` | 5 / 15 | Account lock after wrong passwords |
| `lockout.ip_max_attempts` / `ip_minutes` | 20 / 60 | IP block after failures across all accounts |
| `password.expiry_days` | `null` | Global expiry (`users.password_expiry_days` overrides) |
| `email_otp.*` | on, `['super-admin']`, 10 min, 60 s resend, 5 tries | Email one-time codes |
| `two_factor.refresh_hours` / `super_admin_refresh_hours` | `null` | Re-check remember-me sessions |
| `otp_protect.remember_minutes` | 15 | How long a verify-identity check lasts |
| `recaptcha.*` | off | reCAPTCHA v2 on login and registration (`AUTHMAN_RECAPTCHA`, `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`) |
| `avatar.*` | `public` disk, 2048 KB, 1024 px | Profile pictures |
| `profile.extra_links` | Appearance | Extra links in the settings navigation |
| `routes.*` | `web`, `settings/profile`, `settings/security` | Middleware and profile paths |
| `routes.admin_prefix` / `admin_middleware` | `admin/auth` / `web`, `auth`, `verified` | Where the access admin lives |
| `permissions` | Access, WebMS, File manager | The permission catalog (below) |

## Behaviour worth knowing

- **One login field.** It is named `login`, and authman sets `fortify.username` to `login`. Password reset still uses `email`.
- **No account enumeration.** An unknown login and a wrong password get the same message. Unknown logins lock out exactly like real ones. "Inactive" is only said after a correct password.
- **Failures that never count toward lockout:** inactive accounts, i.e. any failure where the password was right.
- **Email codes** apply to users who enabled them or hold a role in `email_otp.required_roles`, unless they use an authenticator app. Passkey logins skip both.
- **Forced and expired passwords** redirect every request to `/password/change` until changed. JSON requests get 403.
- **Sensitive actions.**
  - On routes, use the `authman.otp` middleware (or `authman.otp:5` for a 5-minute window).
  - In Livewire actions, use `WithOtpProtection` and `if (! $this->ensureOtpVerified()) { return; }`.
- **Unlocking:** `php artisan authman:unblock --ip=1.2.3.4` or `--user=email|username|id`. A password reset also lifts an account lock.
- **Passkeys** are listed and removed by delete token, never by id.
- **Events** for an audit log to subscribe to: `UserLoggedIn`, `LoginFailed`, `UserLocked`, `IpBlocked`, `PasswordChanged`, `ProfileUpdated`, `EmailChanged`.
- **Cache settings authman changes:**
  - **`cache.serializable_classes`** gets `Illuminate\Support\Collection` added. The permission manager caches permission lists as a Collection. Laravel 13 doesn't unserialize objects by default, so without this entry every cache hit on a database, file or Redis store comes back broken. A host value of `true`, or no value at all, already allows every class and is left unchanged.
  - **`fortify.limiters.login`** is switched off, because authman's account lock and IP block replace it.

## Access admin

`<x-authman::admin-nav />` (added to the starter-kit sidebar by `authman:install`) links the screens the signed-in user may open, under `authman.routes.admin_prefix` (default `/admin/auth`, route names `authman.admin.*`, middleware `authman.routes.admin_middleware` + `can:authman.access`):

| Screen | Permission |
|---|---|
| Roles: list, create, edit, delete | `authman.roles.read` / `create` / `update` / `delete` |
| Sign-in attempts | `authman.security.read` |
| Blocked access: unblock IPs, unlock accounts | `authman.security.read`; acting needs `authman.security.update` |

Roles get an allow-only permission matrix and an optional "inherits from" role (its permissions show as locked cells). System roles (`is_system`, or the super-admin slug) can't be edited or deleted; roles still given to users, or inherited by other roles, can't be deleted. Deletes and unblocks go by delete token, never by id.

## Permission catalog

The role screen lists the abilities in `config('authman.permissions')`: group name => abilities, as a list or `ability => label`. "webms.page.publish.update" shows as resource "Page Publish", action "Update". authman's own group (Access) is included, and so are WebMS and the file manager when they're installed; they only check Laravel Gate abilities and know nothing about authman. Add your own:

```php
'permissions' => [
    // ...authman's defaults...
    'Shop' => ['shop.orders.read', 'shop.orders.refund' => 'Refund orders'],
],
```

Then run `php artisan authman:sync-permissions` (and on every deploy). It writes the catalog to the permission manager; `--prune` removes permissions it created that you no longer declare, and never touches system permissions or ones created another way. Your code keeps calling `Gate`, `can()`, `@can` and `can:` middleware as usual.

## Testing the package

```bash
cd packages/authman
composer install
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint
vendor/bin/pest
```

## Licence

MIT.
