<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Models\Invitation;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\UserDeletion;
use VmEngine\Authman\Support\Users;
use VmEngine\Authman\Tests\Fixtures\User;

function usersAdmin(string ...$extra): User
{
    $admin = grantAbilities(makeUser(['email' => 'admin@example.test', 'name' => 'Admin']), 'authman.access', 'authman.users.read', ...$extra);
    test()->actingAs($admin);

    return $admin;
}

/**
 * @return list<string>
 */
function listedNames(mixed $component): array
{
    return collect($component->instance()->users->items())->pluck('name')->all();
}

it('needs authman.users.read', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access'));

    Livewire::test('authman::admin.users')->assertForbidden();
});

it('lists users and filters them', function (): void {
    usersAdmin();
    Role::query()->create(['name' => 'Editor', 'slug' => 'editor']);
    makeUser(['email' => 'ed@example.test', 'name' => 'Ed Editor', 'username' => 'ed'])->assignRole('editor');
    makeUser(['email' => 'ina@example.test', 'name' => 'Ina Inactive', 'status' => AccountStatus::Inactive, 'email_verified_at' => null]);
    makeUser(['email' => 'lou@example.test', 'name' => 'Lou Locked', 'blocked_until' => now()->addHour()]);
    makeUser(['email' => 'tom@example.test', 'name' => 'Tom Totp', 'two_factor_confirmed_at' => now()]);
    $ivy = makeUser(['email' => 'ivy@example.test', 'name' => 'Ivy Invited']);
    Invitation::query()->create(['user_id' => $ivy->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay()]);

    $this->get(route('authman.admin.users.index'))->assertOk()->assertSee('Ed Editor')->assertSee('Ina Inactive');

    $component = Livewire::test('authman::admin.users');

    expect(listedNames($component->set('search', 'editor')))->toBe(['Ed Editor'])
        ->and(listedNames($component->set('search', '')->set('role', 'editor')))->toBe(['Ed Editor'])
        ->and(listedNames($component->set('role', '')->set('status', 'inactive')))->toBe(['Ina Inactive'])
        ->and(listedNames($component->set('status', 'locked')))->toBe(['Lou Locked'])
        ->and(listedNames($component->set('status', 'invited')))->toBe(['Ivy Invited'])
        ->and(listedNames($component->set('status', '')->set('verified', 'no')))->toBe(['Ina Inactive'])
        ->and(listedNames($component->set('verified', '')->set('twoFactor', 'yes')))->toBe(['Tom Totp']);
});

it('moves users to the trash by token and restores them', function (): void {
    usersAdmin('authman.users.delete');
    $ada = makeUser(['email' => 'gone@example.test', 'name' => 'Ada Gone']);

    Livewire::test('authman::admin.users')->call('delete', $ada->delete_token);
    expect(Users::find($ada->id))->toBeNull();

    $component = Livewire::test('authman::admin.users')->set('deleted', true);
    expect(listedNames($component))->toBe(['Ada Gone']);

    $component->call('restore', Users::find($ada->id, onlyDeleted: true)?->delete_token);
    expect(Users::find($ada->id)?->email)->toBe('gone@example.test');
});

it('refuses to delete yourself, the last super admin, a super admin you are not, or a forged token', function (): void {
    $admin = usersAdmin('authman.users.delete');
    $root = makeSuperAdmin(['email' => 'root@example.test']);

    Livewire::test('authman::admin.users')
        ->call('delete', $admin->delete_token)
        ->call('delete', $root->delete_token)
        ->call('delete', 'forged');

    expect(Users::find($admin->id))->not->toBeNull()
        ->and(Users::find($root->id))->not->toBeNull();
});

it('deletes for good only with force_delete and a fresh identity check', function (): void {
    usersAdmin('authman.users.delete', 'authman.users.force_delete');
    $ada = makeUser(['email' => 'gone@example.test']);
    app(UserDeletion::class)->delete($ada);
    $token = (string) Users::find($ada->id, onlyDeleted: true)?->delete_token;

    Livewire::test('authman::admin.users')->set('deleted', true)->call('forceDelete', $token)
        ->assertRedirect(route('authman.verify-identity'));
    expect(Users::find($ada->id, onlyDeleted: true))->not->toBeNull();

    session(['authman.otp_verified_at' => now()->getTimestamp()]);
    Livewire::test('authman::admin.users')->set('deleted', true)->call('forceDelete', $token);

    expect(User::withTrashed()->whereKey($ada->id)->exists())->toBeFalse();
});

it('needs authman.users.force_delete to delete for good', function (): void {
    usersAdmin('authman.users.delete');
    $ada = makeUser(['email' => 'gone@example.test']);
    app(UserDeletion::class)->delete($ada);

    Livewire::test('authman::admin.users')->set('deleted', true)
        ->call('forceDelete', (string) Users::find($ada->id, onlyDeleted: true)?->delete_token)
        ->assertForbidden();
});

it('shows listed fields as columns and filters', function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->string('department')->nullable());
    config(['authman.user_fields' => ['department' => ['type' => 'select', 'options' => ['it' => 'IT', 'hr' => 'HR'], 'list' => true]]]);
    usersAdmin();
    makeUser(['email' => 'it@example.test', 'name' => 'Ian IT', 'department' => 'it']);
    makeUser(['email' => 'hr@example.test', 'name' => 'Hana HR', 'department' => 'hr']);

    $component = Livewire::test('authman::admin.users')->assertSee('Department')->set('fieldFilters.department', 'hr');

    expect(listedNames($component))->toBe(['Hana HR']);
});

it('runs the same number of queries however many rows it shows', function (): void {
    usersAdmin('authman.users.update', 'authman.users.delete', 'authman.users.permissions', 'authman.users.impersonate');
    $queriesFor = function (int $extraUsers): int {
        User::query()->where('email', 'like', 'row%')->forceDelete();
        foreach (range(1, $extraUsers) as $index) {
            makeUser(['email' => "row{$index}@example.test", 'name' => "Row {$index}"]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test('authman::admin.users')->assertOk();

        return count(DB::getQueryLog());
    };

    $queriesFor(1); // warm-up: the first render also loads the admin's own roles and permissions

    expect($queriesFor(13))->toBe($queriesFor(3));
});
