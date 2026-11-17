<?php

declare(strict_types=1);

namespace VmEngine\Authman\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * What authman needs from the host's User model. HasAuthman implements every method
 * except isSuperAdmin(), which the permission manager's PermissionTrait provides.
 */
interface AuthmanUser extends Authenticatable
{
    public function isActive(): bool;

    public function lockedUntil(): ?CarbonInterface;

    public function lockUntil(?CarbonInterface $until): void;

    public function mustChangePassword(): bool;

    public function passwordHasExpired(): bool;

    public function changePassword(string $password): void;

    public function usesAuthenticatorApp(): bool;

    public function requiresEmailOtp(): bool;

    public function recordLogin(): void;

    public function markTwoFactorPassed(): void;

    public function lastTwoFactorAt(): ?CarbonInterface;

    public function avatarUrl(): ?string;

    public function isSuperAdmin(): bool;
}
