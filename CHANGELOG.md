# Changelog

## 0.1.0 (unreleased)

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
