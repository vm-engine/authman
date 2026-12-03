<?php

declare(strict_types=1);

namespace VmEngine\Authman\Listeners;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Events\EmailChanged;
use VmEngine\Authman\Events\ImpersonationStarted;
use VmEngine\Authman\Events\ImpersonationStopped;
use VmEngine\Authman\Events\IpBlocked;
use VmEngine\Authman\Events\PasswordChanged;
use VmEngine\Authman\Events\ProfileUpdated;
use VmEngine\Authman\Events\RoleCreated;
use VmEngine\Authman\Events\RoleDeleted;
use VmEngine\Authman\Events\RoleUpdated;
use VmEngine\Authman\Events\UserCreated;
use VmEngine\Authman\Events\UserDeleted;
use VmEngine\Authman\Events\UserLocked;
use VmEngine\Authman\Events\UserPermissionsChanged;
use VmEngine\Authman\Events\UserRolesChanged;
use VmEngine\Authman\Events\UserUpdated;
use VmEngine\Authman\Support\Audit;

/**
 * authman's events as activity log entries. Sign-ins and failed sign-ins stay in login_attempts.
 */
final class ActivitySubscriber
{
    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            PasswordChanged::class => 'passwordChanged',
            EmailChanged::class => 'emailChanged',
            ProfileUpdated::class => 'profileUpdated',
            UserLocked::class => 'userLocked',
            IpBlocked::class => 'ipBlocked',
            ImpersonationStarted::class => 'impersonationStarted',
            ImpersonationStopped::class => 'impersonationStopped',
            UserCreated::class => 'userCreated',
            UserUpdated::class => 'userUpdated',
            UserDeleted::class => 'userDeleted',
            UserRolesChanged::class => 'userRolesChanged',
            UserPermissionsChanged::class => 'userPermissionsChanged',
            RoleCreated::class => 'roleCreated',
            RoleUpdated::class => 'roleUpdated',
            RoleDeleted::class => 'roleDeleted',
        ];
    }

    public function passwordChanged(PasswordChanged $event): void
    {
        // Nobody signed in: a password reset or an accepted invitation, done by the user.
        $signedIn = Auth::guard((string) config('fortify.guard', 'web'))->check();
        $this->record(ActivityEvent::PasswordChanged, $event->user, actor: $signedIn ? null : $event->user);
    }

    public function emailChanged(EmailChanged $event): void
    {
        $this->record(ActivityEvent::EmailChanged, $event->user, ['before' => ['email' => $event->oldEmail], 'after' => ['email' => $event->newEmail]]);
    }

    public function profileUpdated(ProfileUpdated $event): void
    {
        if ($event->changes !== []) {
            $this->record(ActivityEvent::ProfileUpdated, $event->user, $event->changes);
        }
    }

    public function userLocked(UserLocked $event): void
    {
        $this->record(ActivityEvent::UserLocked, $event->user);
    }

    public function ipBlocked(IpBlocked $event): void
    {
        Audit::record(ActivityEvent::IpBlocked->value, null, ['ip' => $event->ip, 'until' => $event->until->toDateTimeString()]);
    }

    public function impersonationStarted(ImpersonationStarted $event): void
    {
        $this->record(ActivityEvent::ImpersonationStarted, $event->user, actor: $event->impersonator);
    }

    public function impersonationStopped(ImpersonationStopped $event): void
    {
        $this->record(ActivityEvent::ImpersonationStopped, $event->user, actor: $event->impersonator);
    }

    public function userCreated(UserCreated $event): void
    {
        $this->record(ActivityEvent::UserCreated, $event->user);
    }

    public function userUpdated(UserUpdated $event): void
    {
        if ($event->changes !== []) {
            $this->record(ActivityEvent::UserUpdated, $event->user, $event->changes);
        }
    }

    public function userDeleted(UserDeleted $event): void
    {
        $this->record($event->permanent ? ActivityEvent::UserDeletedPermanently : ActivityEvent::UserDeleted, $event->user);
    }

    public function userRolesChanged(UserRolesChanged $event): void
    {
        $this->record(ActivityEvent::UserRolesChanged, $event->user, Audit::diff(['roles' => $event->before], ['roles' => $event->after]));
    }

    public function userPermissionsChanged(UserPermissionsChanged $event): void
    {
        $this->record(ActivityEvent::UserPermissionsChanged, $event->user, Audit::diff($event->before, $event->after));
    }

    public function roleCreated(RoleCreated $event): void
    {
        Audit::record(ActivityEvent::RoleCreated->value, $event->role, ['after' => $event->attributes]);
    }

    public function roleUpdated(RoleUpdated $event): void
    {
        $before = (array) ($event->before['permissions'] ?? []);
        $after = (array) ($event->after['permissions'] ?? []);
        $properties = [
            ...Audit::diff(Arr::except($event->before, 'permissions'), Arr::except($event->after, 'permissions')),
            ...array_filter([
                'permissions_added' => array_values(array_diff($after, $before)),
                'permissions_removed' => array_values(array_diff($before, $after)),
            ]),
        ];

        if ($properties !== []) {
            Audit::record(ActivityEvent::RoleUpdated->value, $event->role, $properties);
        }
    }

    public function roleDeleted(RoleDeleted $event): void
    {
        Audit::record(ActivityEvent::RoleDeleted->value, $event->role);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(ActivityEvent $event, AuthmanUser $user, array $properties = [], ?AuthmanUser $actor = null): void
    {
        Audit::record(
            $event->value,
            $user instanceof Model ? $user : null,
            $properties,
            actor: $actor instanceof Model ? $actor : null,
        );
    }
}
