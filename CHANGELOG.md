# Changelog

## 0.3.1 - 2026-12-08

### Security

- **No granting what you don't hold.** A non super admin can only give abilities they hold themselves: adding them to a role's matrix, picking a parent role that carries them, giving a user a role that carries them, or a per-user allow. Keeping, removing and denying are unchanged. New `UserGuard::cannotGrant()` and the `refused_grant_unheld` line.
- **Impersonation** also refuses anyone the actor may not manage (`UserGuard::cannotManage()`), so an admin can no longer sign in as another admin who can open the access admin. Super admins still can.
- **Registration** checks reCAPTCHA before validating the form, so "The email has already been taken" no longer answers a request that skipped the captcha.
- **Email-code challenge** refuses an IP that is already blocked, as the password and passkey sign-ins do.

### Upgrade

- Admins who are not super admins now need to hold an ability to grant it. Give the roles that manage roles and permissions the abilities they hand out, or let a super admin do it.

## 0.3.0 - 2026-12-07

### Added

- **Error summary** (`<x-authman::error-summary />`) and `WithErrorSummary::validateOrFocus()`: the user and role forms list every error at the top and scroll to the first invalid field.
- **Password confirmation on the admin user form**, and a one-line password rule (`PasswordHint`) under new-password fields on register, reset, invitation, forced change and security.
- **Required marker.** Labels of required controls (and of `user_fields` with a `required` rule) get an asterisk from `authman.css`.
- **Lockout warning.** The last two failed tries show "N attempts left"; known and unknown logins read the same.
- **Email-code screen:** shows the masked address the code went to, focuses the first box, has a 30-second resend cooldown and a link back to sign in.
- **Registration fields.** `user_fields` entries with `'register'` in `on` are validated and saved on the register screen (`<x-authman::register-fields />`, or the host view in `registration.fields_view`).
- **`registration.role`.** A role slug assigned to every new registrant, inside the same transaction; registration fails with a clear error if the role does not exist.
- User field and option labels pass through `__()`, so a host can translate them.
- Translatable permission matrix: `action_*`, `group_*` and `resource_*` lines (a host may also translate the English headline as a JSON key).

### Changed

- **Users, sign-in attempts and activity lists** use the shared `<x-ui::filter-bar>`: a Filter button toggles a collapsed panel with the search and filters, with a reset button and the match count. Needs a `vm-engine/ui-kit` release that includes the filter components.
- The permission matrix has a "select all" checkbox per row and per group (indeterminate when partly selected) instead of text buttons; the user and role forms are centered.
- Field descriptions go below the input, and descriptions and errors are smaller than the label.
- A password confirmation mismatch is its own error on `password_confirmation` (`same:password`), so it shows together with the length error.
- Security page: one card per task; a role-required email code shows a "Required" badge instead of a disabled switch. Register screen is grouped into account, personal details and password.
- Two-factor setup: the QR code is always dark on light, the manual key is grouped in fours, and a wrong code clears the digits and refocuses the first box.
- Profile: "Save profile" is separate from the photo button, which stays disabled until a file is chosen.

### Fixed

- `UserFields` reads backed-enum attributes (it cast them with `(string)` and crashed).
- All migrations can run on a host that already has some of the tables, columns or indexes; `down()` of the users migration keeps `must_change_password`.

## 0.2.0 - 2026-12-04

### Added

- **Sidebar menu config.** `nav.items` in `config/authman.php` holds the menu `<x-authman::admin-nav />` renders: links (`label`, `route`, `icon`, `ability`, `active`) and package nav groups (`['component' => 'vendor::name']`, e.g. `webms::admin-sidebar`). Component entries are skipped when their view does not exist.
- **`authman:add-menu vendor::name`** adds a package's nav component to `nav.items` in the host `config/authman.php` (and copies authman's default section first if the host config has none). It reports failure instead of success when the config's `nav` block has an unexpected shape.

### Changed

- The five access admin links moved from code into the default `nav.items` (each lists `authman.access` plus its own ability, as before). A host config published before this release has no `nav` key and gets the defaults.
- Entries added through `nav.items` need only their own ability, not `authman.access`.
- `vm-engine/ui-kit` constraint widened to `^0.1 || ^0.2`.

## 0.1.0 - 2026-12-03

First release: core authentication, the access admin and the activity log (sub-projects 1 to 3 of the synapps-auth port).

### Added

- **Login.** Fortify login by email or username through one `login` field. Account lockout and IP blocking, persisted in `users.blocked_until` and `blocked_ips`. Every attempt recorded in `login_attempts`. reCAPTCHA v2. Identical answers for unknown logins and wrong passwords.
- **Second factors.** Email OTP for users who enable it or hold a required role; an authenticator app takes precedence. Passkey login guarded by IP block and account status. Remember-me 2FA refresh. `authman.otp` middleware and the `WithOtpProtection` Livewire trait for sensitive actions.
- **Password policy.** Forced change for temporary passwords; global and per-user expiry.
- **Screens.** All Fortify screens, OTP challenge, password change, verify identity, profile (username, verified email change, avatar) and security (password, authenticator app, passkeys removed by delete token, email codes), as free Flux views rendered in the host layouts.
- **Access admin.** Roles (allow-only permission matrix, single inheritance, protected system roles), sign-in attempts and blocked access (unblock IPs, unlock accounts) screens; `<x-authman::admin-nav />` sidebar links; `authman.access` and per-screen permissions.
- **Users admin.** User list with filters and a trash; create by invitation or temporary password; edit with roles, unlock, authenticator reset and recent sign-ins; delete with email/username anonymisation, restore, and permanent delete refused while restricting foreign keys point at the user; guards so only super admins manage super admins and other admins, and nobody removes themselves or the last super admin.
- **Per-user permissions.** Allow or deny single abilities on top of roles, with expiry.
- **Extra user data.** `authman.user_fields` (declared fields on the user form, profile and list) and `authman.user_sections` (`UserFormSection` classes), saved in the user's transaction; events `UserCreated`, `UserUpdated`, `UserDeleted`.
- **Invitations.** Single-use, expiring, hashed links; resend voids the old one.
- **Impersonation.** Sign in as a user with a banner and Stop; credential and admin pages closed meanwhile; events `ImpersonationStarted`, `ImpersonationStopped`.
- **Permission catalog.** `config('authman.permissions')` with guarded WebMS and file-manager groups, written to the permission manager by `authman:sync-permissions` (`--prune`).
- **Commands.** `authman:install`, `authman:super-admin`, `authman:sync-permissions`, `authman:unblock`.
- **Events.** `UserLoggedIn`, `LoginFailed`, `UserLocked`, `IpBlocked`, `PasswordChanged`, `ProfileUpdated`, `EmailChanged`.
- **Translations:** English and Indonesian.
- **Identity-code limit.** The verify-identity screen allows 5 code guesses per minute per account, whatever the IP, matching Fortify's two-factor challenge.
- **Role parent check.** A role can only inherit from a role the form offers: never a system role, never itself.
- **Permission manager cache on Laravel 13.** authman adds `Illuminate\Support\Collection` to `cache.serializable_classes` (unless every class is already allowed). Without it, the permission manager's cached permission lists come back broken from database, file and Redis stores.
- **Activity log.** authman's account, user, role and permission events, changes to the models in `authman.audit.models` (with per-model and global excluded columns), and your own entries via `Audit::record()`. Entries record who (including the admin behind an impersonated session), IP, country and device, with encrypted before/after values; they're written after the transaction commits. Admin screen with filters and a details dialog (`authman.activity.read`), a recent-activity panel on the user page, and a Settings → Activity page with each user's sign-ins and actions. New events `RoleCreated`, `RoleUpdated`, `RoleDeleted`, `UserRolesChanged`, `UserPermissionsChanged`; `UserUpdated` and `ProfileUpdated` carry `$changes`.
- **Country lookup.** Sign-in attempts and activity entries get a country from a MaxMind GeoLite2 file (`authman:geoip-update`, scheduled weekly) or Cloudflare's header; country column and filter on sign-in attempts.
- **Retention.** `authman.audit.retention_days` (365) prunes the activity log and sign-in attempts daily.
