<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Enums\ActivityEvent;
use VmEngine\Authman\Events\UserCreated;
use VmEngine\Authman\Events\UserUpdated;
use VmEngine\Authman\Models\Invitation;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Notifications\InvitationMail;
use VmEngine\Authman\Support\Audit;
use VmEngine\Authman\Tests\Fixtures\NicknameSection;
use VmEngine\Authman\Tests\Fixtures\User;

beforeEach(function (): void {
    Notification::fake();
    Role::query()->create(['name' => 'Editor', 'slug' => 'editor']);
});

function formAdmin(string ...$abilities): User
{
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test', 'name' => 'Admin']), 'authman.access', ...$abilities);
    test()->actingAs($admin);

    return $admin;
}

it('creates a user by invitation, with roles', function (): void {
    Event::fake([UserCreated::class]);
    formAdmin('authman.users.create', 'authman.roles.update');

    $component = Livewire::test('authman::admin.user-form')
        ->set('name', 'Grace Hopper')->set('email', 'grace@example.test')->set('username', 'grace')
        ->set('roles', ['editor'])
        ->call('save')
        ->assertHasNoErrors();

    $grace = User::query()->where('email', 'grace@example.test')->firstOrFail();
    $component->assertRedirect(route('authman.admin.users.edit', $grace->id));
    expect($grace->hasRole('editor'))->toBeTrue()
        ->and($grace->hasPendingInvitation())->toBeTrue()
        ->and($grace->email_verified_at)->toBeNull();
    Notification::assertSentTo($grace, InvitationMail::class);
    Event::assertDispatched(UserCreated::class);
});

it('creates a user with a temporary password they must change', function (): void {
    formAdmin('authman.users.create');

    Livewire::test('authman::admin.user-form')
        ->set('name', 'Linus')->set('email', 'linus@example.test')
        ->set('passwordMode', 'password')->set('password', 'Temp-pass-123!')->set('password_confirmation', 'Temp-pass-123!')
        ->call('save')->assertHasNoErrors();

    $linus = User::query()->where('email', 'linus@example.test')->firstOrFail();
    expect(Hash::check('Temp-pass-123!', $linus->password))->toBeTrue()
        ->and($linus->must_change_password)->toBeTrue()
        ->and(Invitation::query()->count())->toBe(0);
});

it('refuses roles without roles.update', function (): void {
    formAdmin('authman.users.create');

    Livewire::test('authman::admin.user-form')->assertSet('canAssignRoles', false)
        ->set('name', 'X')->set('email', 'x@example.test')->set('roles', ['editor'])
        ->call('save')->assertHasErrors('roles');

    expect(User::query()->where('email', 'x@example.test')->exists())->toBeFalse();
});

it('refuses the super admin role to non super admins', function (): void {
    makeSuperAdmin(['email' => 'root@example.test']);
    formAdmin('authman.users.create', 'authman.roles.update');

    Livewire::test('authman::admin.user-form')
        ->set('name', 'X')->set('email', 'x@example.test')->set('roles', ['super-admin'])
        ->call('save')->assertHasErrors('roles');

    expect(User::query()->where('email', 'x@example.test')->exists())->toBeFalse();
});

it('keeps non super admins away from super admins', function (): void {
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    formAdmin('authman.users.update');

    Livewire::test('authman::admin.user-form', ['user' => (string) $root->id])->assertForbidden();
});

it('edits a user, and a new temporary password keeps its must-change flag', function (): void {
    Event::fake([UserUpdated::class]);
    formAdmin('authman.users.update');
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe', 'must_change_password' => true]);

    Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])
        ->assertSet('email', 'joe@example.test')
        ->set('name', 'Joe Bloggs')->set('status', 'inactive')->set('emailVerified', false)
        ->set('password', 'Another-pass-1!')->set('password_confirmation', 'Another-pass-1!')->set('mustChangePassword', true)
        ->call('save')->assertHasNoErrors();

    $joe->refresh();
    expect($joe->name)->toBe('Joe Bloggs')
        ->and($joe->status)->toBe(AccountStatus::Inactive)
        ->and($joe->email_verified_at)->toBeNull()
        ->and(Hash::check('Another-pass-1!', $joe->password))->toBeTrue()
        ->and($joe->must_change_password)->toBeTrue();
    Event::assertDispatched(UserUpdated::class);
});

it('will not deactivate you, or the last super admin', function (): void {
    $root = makeSuperAdmin(['email' => 'root@example.test']);
    $this->actingAs($root);

    Livewire::test('authman::admin.user-form', ['user' => (string) $root->id])
        ->set('status', 'inactive')->call('save')->assertHasErrors('status');

    expect($root->fresh()->isActive())->toBeTrue();
});

it('unlocks, turns off the authenticator app and resends the invitation', function (): void {
    formAdmin('authman.users.update');
    $joe = makeUser([
        'email' => 'joe@example.test',
        'blocked_until' => now()->addHour(),
        'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
        'two_factor_confirmed_at' => now(),
    ]);
    Invitation::query()->create(['user_id' => $joe->id, 'token_hash' => str_repeat('c', 64), 'expires_at' => now()->addDay()]);

    Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])
        ->assertSee(__('authman::authman.user_unlock'))
        ->call('unlock')->call('resetTwoFactor')->call('resendInvitation');

    $joe->refresh();
    expect($joe->lockedUntil())->toBeNull()
        ->and($joe->two_factor_secret)->toBeNull()
        ->and(Invitation::query()->where('token_hash', str_repeat('c', 64))->exists())->toBeFalse();
    Notification::assertSentTo($joe, InvitationMail::class);
});

it('saves declared fields and sections in one transaction', function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->string('phone')->nullable());
    Schema::create('user_nicknames', function (Blueprint $table): void {
        $table->foreignId('user_id')->primary();
        $table->string('nickname');
    });
    config([
        'authman.user_fields' => ['phone' => ['type' => 'text', 'rules' => ['nullable', 'string', 'max:30']]],
        'authman.user_sections' => [NicknameSection::class],
    ]);
    NicknameSection::$fail = false;
    formAdmin('authman.users.update');
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);

    Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])
        ->assertSee('Phone')->assertSee('Nickname')
        ->set('fields.phone', '555')->set('extra.nickname', 'JJ')
        ->call('save')->assertHasNoErrors();

    expect($joe->fresh()->phone)->toBe('555')
        ->and(DB::table('user_nicknames')->where('user_id', $joe->id)->value('nickname'))->toBe('JJ');

    NicknameSection::$fail = true;
    expect(fn () => Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])->set('name', 'Changed')->call('save'))
        ->toThrow(RuntimeException::class);
    expect($joe->fresh()->name)->toBe('Joe');
});

it('checks create and update permissions', function (): void {
    formAdmin('authman.users.read');
    $joe = makeUser(['email' => 'joe@example.test']);

    Livewire::test('authman::admin.user-form')->assertForbidden();
    Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])->assertForbidden();
});

it('serves the edit page', function (): void {
    formAdmin('authman.users.update');
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe Page']);

    $this->get(route('authman.admin.users.edit', $joe->id))->assertOk()->assertSee('Joe Page');
});

it('keeps admins from editing other admins, so nobody can take over a stronger account', function (): void {
    formAdmin('authman.users.update');
    $other = grantAbilities(makeUser(['email' => 'other@example.test']), 'authman.access', 'authman.roles.update');

    Livewire::test('authman::admin.user-form', ['user' => (string) $other->id])->assertForbidden();
});

it('shows the user\'s recent activity to those who may read the log', function (): void {
    $admin = formAdmin('authman.users.update');
    $joe = makeUser(['email' => 'joe@example.test', 'name' => 'Joe']);
    Audit::record(ActivityEvent::PasswordChanged->value, $joe, actor: $joe);

    Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])
        ->assertDontSee(__('authman::authman.user_recent_activity'));

    $this->actingAs(grantAbilities($admin, 'authman.activity.read'));

    Livewire::test('authman::admin.user-form', ['user' => (string) $joe->id])
        ->assertSee(__('authman::authman.user_recent_activity'))
        ->assertSee('Password changed')
        ->assertSee(route('authman.admin.activity.index', ['user' => $joe->id]), false);
});

it('asks for the password twice and lists every error in a summary', function (): void {
    formAdmin('authman.users.create');

    Livewire::test('authman::admin.user-form')
        ->set('passwordMode', 'password')->set('password', 'Temp-pass-123!')->set('password_confirmation', 'Other-pass-123!')
        ->call('save')
        ->assertHasErrors(['name', 'email', 'password'])
        ->assertDispatched('authman-invalid')
        ->assertSee(trans_choice('authman::authman.error_summary', 3, ['count' => 3]));
});
