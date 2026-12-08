<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use VmEngine\Authman\Events\EmailChanged;
use VmEngine\Authman\Events\ImpersonationStarted;
use VmEngine\Authman\Events\IpBlocked;
use VmEngine\Authman\Events\UserDeleted;
use VmEngine\Authman\Events\UserLocked;
use VmEngine\Authman\Models\Activity;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\Users;

/**
 * @return list<string>
 */
function loggedEvents(): array
{
    return Activity::query()->orderBy('id')->pluck('event')->all();
}

function lastEntry(): Activity
{
    return Activity::query()->latest('id')->firstOrFail();
}

it('logs account security events', function (): void {
    $ada = makeUser(['name' => 'Ada']);

    $ada->forceFill(['password' => 'Changed-pass-1'])->save(); // nobody signed in: a reset, by Ada
    EmailChanged::dispatch($ada, 'old@example.test', 'ada@example.test');
    UserLocked::dispatch($ada);
    IpBlocked::dispatch('203.0.113.9', now()->addHour());

    expect(loggedEvents())->toBe(['password_changed', 'email_changed', 'user_locked', 'ip_blocked'])
        ->and(Activity::query()->where('event', 'password_changed')->value('user_id'))->toEqual($ada->id)
        ->and(Activity::query()->where('event', 'email_changed')->sole()->changes())
        ->toBe([['label' => 'Email', 'before' => 'old@example.test', 'after' => 'ada@example.test']])
        ->and(Activity::query()->where('event', 'user_locked')->value('user_id'))->toBeNull()
        ->and(lastEntry()->extras()[0])->toBe(['label' => 'IP address', 'value' => '203.0.113.9']);
});

it('logs what a profile save changed, and nothing when nothing did', function (): void {
    $this->actingAs(makeUser(['name' => 'Ada']));

    Livewire::test('authman::profile')->set('name', 'Ada Lovelace')->call('save');
    Livewire::test('authman::profile')->call('save');

    expect(loggedEvents())->toBe(['profile_updated'])
        ->and(lastEntry()->changes())->toBe([['label' => 'Name', 'before' => 'Ada', 'after' => 'Ada Lovelace']]);
});

it('logs users created, updated, given roles and deleted from the admin', function (): void {
    Notification::fake();
    Role::query()->create(['name' => 'Editor', 'slug' => 'editor']);
    $admin = grantAbilities(
        makeUser(['email' => 'admin@example.test', 'name' => 'Admin']),
        'authman.access', 'authman.users.read', 'authman.users.create', 'authman.users.update', 'authman.users.delete', 'authman.roles.update',
    );
    $this->actingAs($admin);

    Livewire::test('authman::admin.user-form')
        ->set('name', 'Grace')->set('email', 'grace@example.test')->set('roles', ['editor'])
        ->call('save')->assertHasNoErrors();
    $grace = Users::query()->where('email', 'grace@example.test')->firstOrFail();

    Livewire::test('authman::admin.user-form', ['user' => (string) $grace->getKey()])
        ->set('name', 'Grace Hopper')->set('roles', [])
        ->call('save')->assertHasNoErrors();

    Livewire::test('authman::admin.users')->call('delete', $grace->getAttribute('delete_token'));

    expect(loggedEvents())->toBe(['user_created', 'user_roles_changed', 'user_updated', 'user_roles_changed', 'user_deleted'])
        ->and(Activity::query()->where('event', 'user_updated')->sole()->changes())
        ->toBe([['label' => 'Name', 'before' => 'Grace', 'after' => 'Grace Hopper']])
        ->and(Activity::query()->where('event', 'user_roles_changed')->orderBy('id')->first()?->changes())
        ->toBe([['label' => 'Roles', 'before' => '—', 'after' => 'editor']])
        ->and(Activity::query()->where('user_id', $admin->id)->count())->toBe(5);
});

it('logs roles created, changed and deleted, with the permission changes', function (): void {
    config(['authman.permissions' => ['Shop' => ['shop.read', 'shop.create', 'shop.delete']]]);
    $this->artisan('authman:sync-permissions');
    $this->actingAs(grantAbilities(makeUser(), 'authman.access', 'authman.roles.read', 'authman.roles.create', 'authman.roles.update', 'authman.roles.delete', 'shop.read', 'shop.create'));

    Livewire::test('authman::admin.role-form')->set('name', 'Clerk')->set('permissions', ['shop.read'])->call('save');
    $clerk = Role::query()->where('slug', 'clerk')->firstOrFail();
    Livewire::test('authman::admin.role-form', ['role' => $clerk])->set('permissions', ['shop.create'])->call('save');
    Livewire::test('authman::admin.role-form', ['role' => $clerk])->call('save'); // nothing changed: nothing logged
    Livewire::test('authman::admin.roles')->call('delete', $clerk->delete_token);

    expect(loggedEvents())->toBe(['role_created', 'role_updated', 'role_deleted'])
        ->and(Activity::query()->where('event', 'role_updated')->sole()->extras())->toBe([
            ['label' => 'Permissions added', 'value' => 'shop.create'],
            ['label' => 'Permissions removed', 'value' => 'shop.read'],
        ])
        ->and(lastEntry()->subjectLabel())->toBe('Clerk');
});

it('logs per-user permission changes', function (): void {
    config(['authman.permissions' => ['Shop' => ['shop.read', 'shop.create']]]);
    $this->artisan('authman:sync-permissions');
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.users.permissions'));
    $joe = makeUser(['email' => 'joe@example.test']);

    Livewire::test('authman::admin.user-permissions', ['user' => (string) $joe->id])
        ->call('cycle', 'shop.read')->call('cycle', 'shop.read') // allowed, then denied
        ->call('save');

    expect(loggedEvents())->toBe(['user_permissions_changed'])
        ->and(lastEntry()->changes())->toBe([['label' => 'shop.read', 'before' => '—', 'after' => 'deny']]);
});

it('logs impersonation as done by the admin, and permanent deletes', function (): void {
    $admin = makeUser(['email' => 'admin@example.test', 'name' => 'Admin']);
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);

    ImpersonationStarted::dispatch($admin, $joe);
    UserDeleted::dispatch($joe, true);

    expect(Activity::query()->where('event', 'impersonation_started')->sole()->only(['user_id', 'subject_id']))
        ->toEqual(['user_id' => $admin->id, 'subject_id' => (string) $joe->id])
        ->and(lastEntry()->event)->toBe('user_deleted_permanently')
        ->and(lastEntry()->subjectLabel())->toBe('Joe');
});

it('logs the super admin role given from the console', function (): void {
    makeUser(['email' => 'root@example.test']);

    $this->artisan('authman:super-admin', ['email' => 'root@example.test'])->assertSuccessful();

    expect(lastEntry()->event)->toBe('user_roles_changed')
        ->and(lastEntry()->user_id)->toBeNull()
        ->and(lastEntry()->changes())->toBe([['label' => 'Roles', 'before' => '—', 'after' => 'super-admin']]);
});
