<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Tests\Fixtures\User;

it('gives roles, blocked IPs and users delete tokens', function (): void {
    $role = Role::query()->create(['name' => 'Editor', 'slug' => 'editor'])->fresh();
    $ip = BlockedIp::query()->create(['ip_address' => '10.0.0.1', 'blocked_until' => now()->addHour(), 'reason' => 'too_many_failures'])->fresh();
    $user = makeUser();

    expect(Role::validateDeleteToken($role->delete_token))->toBe((string) $role->id)
        ->and(BlockedIp::validateDeleteToken($ip->delete_token))->toBe((string) $ip->id)
        ->and(User::validateDeleteToken($user->delete_token))->toBe((string) $user->id)
        ->and(Role::validateDeleteToken($user->delete_token))->toBeFalse();
});

it('knows system roles', function (): void {
    expect(Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin'])->isSystem())->toBeTrue()
        ->and(Role::query()->create(['name' => 'Locked', 'slug' => 'locked', 'is_system' => true])->isSystem())->toBeTrue()
        ->and(Role::query()->create(['name' => 'Editor', 'slug' => 'editor'])->isSystem())->toBeFalse();
});

it('grants abilities through a role for tests', function (): void {
    $user = grantAbilities(makeUser(), 'authman.roles.read');

    expect(Gate::forUser($user)->allows('authman.roles.read'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('authman.roles.delete'))->toBeFalse();
});
