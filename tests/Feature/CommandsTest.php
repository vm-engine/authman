<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Tests\Fixtures\User;

it('creates a super admin', function (): void {
    $this->artisan('authman:super-admin', ['email' => 'root@example.test', '--name' => 'Root', '--password' => 'Secret-pass-123'])
        ->assertSuccessful();

    $user = User::query()->where('email', 'root@example.test')->firstOrFail();
    expect($user->isSuperAdmin())->toBeTrue()
        ->and(Hash::check('Secret-pass-123', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
    expect(Role::query()->where('slug', 'super-admin')->value('is_system'))->toBeTruthy();
});

it('promotes an existing user and is safe to run twice', function (): void {
    $user = makeUser();

    $this->artisan('authman:super-admin', ['email' => 'ada@example.test'])->assertSuccessful();
    $this->artisan('authman:super-admin', ['email' => 'ada@example.test'])->assertSuccessful();

    expect($user->fresh()->isSuperAdmin())->toBeTrue()
        ->and(DB::table('user_roles')->where('user_id', $user->id)->count())->toBe(1);
});

it('refuses to run in production without --force', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    $this->artisan('authman:super-admin', ['email' => 'root@example.test', '--password' => 'Secret-pass-123'])->assertFailed();

    expect(User::query()->where('email', 'root@example.test')->exists())->toBeFalse();

    // Back to testing: WithLaravelMigrations runs migrate:rollback on teardown, which would ask "Are you sure?" in production.
    $this->app->detectEnvironment(fn (): string => 'testing');
});

it('refuses a short password for a new user', function (): void {
    $this->artisan('authman:super-admin', ['email' => 'root@example.test', '--password' => 'short'])->assertFailed();
});

it('unblocks an IP', function (): void {
    BlockedIp::query()->create(['ip_address' => '10.0.0.1', 'blocked_until' => now()->addHour(), 'reason' => 'too_many_failures']);

    $this->artisan('authman:unblock', ['--ip' => '10.0.0.1'])->assertSuccessful();

    expect(BlockedIp::query()->count())->toBe(0);
});

it('unlocks an account found by username', function (): void {
    $user = makeUser(['username' => 'ada', 'blocked_until' => now()->addMinutes(10)]);

    $this->artisan('authman:unblock', ['--user' => 'ada'])->assertSuccessful();

    expect($user->fresh()->lockedUntil())->toBeNull();
});

it('needs --ip or a known --user', function (): void {
    $this->artisan('authman:unblock')->assertFailed();
    $this->artisan('authman:unblock', ['--user' => 'nobody'])->assertFailed();
});
