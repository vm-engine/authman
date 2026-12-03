<?php

declare(strict_types=1);

namespace VmEngine\Authman\Enums;

/**
 * The entries authman writes itself. Any other activities.event value came from
 * Audit::record() and belongs to the "custom" group.
 */
enum ActivityEvent: string
{
    case PasswordChanged = 'password_changed';
    case EmailChanged = 'email_changed';
    case ProfileUpdated = 'profile_updated';
    case UserLocked = 'user_locked';
    case IpBlocked = 'ip_blocked';
    case ImpersonationStarted = 'impersonation_started';
    case ImpersonationStopped = 'impersonation_stopped';
    case UserCreated = 'user_created';
    case UserUpdated = 'user_updated';
    case UserDeleted = 'user_deleted';
    case UserDeletedPermanently = 'user_deleted_permanently';
    case UserRolesChanged = 'user_roles_changed';
    case UserPermissionsChanged = 'user_permissions_changed';
    case RoleCreated = 'role_created';
    case RoleUpdated = 'role_updated';
    case RoleDeleted = 'role_deleted';
    case ModelCreated = 'model_created';
    case ModelUpdated = 'model_updated';
    case ModelDeleted = 'model_deleted';
    case ModelRestored = 'model_restored';

    public const GROUPS = ['security', 'users', 'access', 'models', 'custom'];

    public function group(): string
    {
        return match ($this) {
            self::PasswordChanged, self::EmailChanged, self::ProfileUpdated, self::UserLocked, self::IpBlocked,
            self::ImpersonationStarted, self::ImpersonationStopped => 'security',
            self::UserCreated, self::UserUpdated, self::UserDeleted, self::UserDeletedPermanently => 'users',
            self::UserRolesChanged, self::UserPermissionsChanged, self::RoleCreated, self::RoleUpdated, self::RoleDeleted => 'access',
            self::ModelCreated, self::ModelUpdated, self::ModelDeleted, self::ModelRestored => 'models',
        };
    }

    /**
     * @return list<string>
     */
    public static function valuesIn(string $group): array
    {
        return array_values(array_map(
            static fn (self $event): string => $event->value,
            array_filter(self::cases(), static fn (self $event): bool => $event->group() === $group),
        ));
    }
}
