<?php

declare(strict_types=1);

namespace VmEngine\Authman\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Events\PasswordChanged;
use VmEngine\Authman\Models\Invitation;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\WireUtil\WithDeleteToken;

/**
 * Implements AuthmanUser on the host User. Use together with the permission manager's
 * PermissionTrait (hasRole(), isSuperAdmin()) and Fortify's TwoFactorAuthenticatable.
 *
 * @property AccountStatus|null $status
 * @property CarbonInterface|null $blocked_until
 * @property bool $must_change_password
 * @property CarbonInterface|null $password_changed_at
 * @property int|null $password_expiry_days
 * @property bool $email_otp_enabled
 * @property CarbonInterface|null $last_2fa_at
 * @property string|null $avatar_path
 */
trait HasAuthman
{
    use WithDeleteToken;

    public static function bootHasAuthman(): void
    {
        static::saving(function (Model $user): void {
            if (! $user->isDirty('password')) {
                return;
            }

            $user->setAttribute('password_changed_at', now());

            // A temporary password is saved together with the flag; any other change clears it.
            if (! $user->isDirty('must_change_password')) {
                $user->setAttribute('must_change_password', false);
            }
        });

        static::saved(function (Model $user): void {
            if ($user instanceof AuthmanUser && $user->wasChanged('password')) {
                PasswordChanged::dispatch($user);
            }
        });
    }

    public function initializeHasAuthman(): void
    {
        $this->mergeFillable(['username']);
        $this->mergeCasts([
            'status' => AccountStatus::class,
            'blocked_until' => 'datetime',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'password_expiry_days' => 'integer',
            'email_otp_enabled' => 'boolean',
            'last_login_at' => 'datetime',
            'last_2fa_at' => 'datetime',
        ]);

        // New models are active before their first save; loaded models get the stored value.
        if (! array_key_exists('status', $this->attributes)) {
            $this->attributes['status'] = AccountStatus::Active->value;
        }
    }

    /**
     * authman sets fortify.username to "login" (one field for email or username), and
     * Fortify reads $user->{Fortify::username()} for the authenticator-app QR label.
     *
     * @return Attribute<string, never>
     */
    protected function login(): Attribute
    {
        return Attribute::get(fn (): string => (string) $this->getAttribute('email'));
    }

    /**
     * @return HasMany<LoginAttempt, $this>
     */
    public function loginAttempts(): HasMany
    {
        return $this->hasMany(LoginAttempt::class, 'user_id');
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class, 'user_id');
    }

    public function hasPendingInvitation(): bool
    {
        return $this->invitations()->pending()->exists();
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active;
    }

    public function lockedUntil(): ?CarbonInterface
    {
        return $this->blocked_until?->isFuture() ? $this->blocked_until : null;
    }

    public function lockUntil(?CarbonInterface $until): void
    {
        $this->forceFill(['blocked_until' => $until])->save();
    }

    public function mustChangePassword(): bool
    {
        return (bool) $this->must_change_password;
    }

    public function passwordHasExpired(): bool
    {
        $days = $this->password_expiry_days ?? config('authman.password.expiry_days');

        if (! is_numeric($days) || (int) $days <= 0) {
            return false;
        }

        $changedAt = $this->password_changed_at ?? $this->created_at;

        return $changedAt === null || $changedAt->copy()->addDays((int) $days)->isPast();
    }

    public function changePassword(string $password): void
    {
        $this->forceFill(['password' => Hash::make($password)])->save();
    }

    public function usesAuthenticatorApp(): bool
    {
        return method_exists($this, 'hasEnabledTwoFactorAuthentication') && $this->hasEnabledTwoFactorAuthentication();
    }

    public function requiresEmailOtp(): bool
    {
        if (! config('authman.email_otp.enabled')) {
            return false;
        }

        if ($this->email_otp_enabled) {
            return true;
        }

        foreach ((array) config('authman.email_otp.required_roles', []) as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    public function recordLogin(): void
    {
        $this->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    public function markTwoFactorPassed(): void
    {
        $this->forceFill(['last_2fa_at' => now()])->saveQuietly();
    }

    public function lastTwoFactorAt(): ?CarbonInterface
    {
        return $this->last_2fa_at;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path === null
            ? null
            : Storage::disk((string) config('authman.avatar.disk'))->url($this->avatar_path);
    }
}
