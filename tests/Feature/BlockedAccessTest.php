<?php

declare(strict_types=1);

use Livewire\Livewire;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Tests\Fixtures\User;

beforeEach(function (): void {
    BlockedIp::query()->create(['ip_address' => '10.0.0.1', 'blocked_until' => now()->addHour(), 'reason' => 'too_many_failures']);
    BlockedIp::query()->create(['ip_address' => '10.0.0.9', 'blocked_until' => now()->subHour(), 'reason' => 'too_many_failures']);
    makeUser(['email' => 'locked@example.test', 'name' => 'Locked Larry', 'blocked_until' => now()->addMinutes(10)]);
    makeUser(['email' => 'free@example.test', 'name' => 'Free Fran']);
});

it('needs authman.security.read', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access'));

    Livewire::test('authman::admin.blocked-access')->assertForbidden();
});

it('lists only active IP blocks and locked accounts', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.security.read'));

    $this->get(route('authman.admin.security.blocked'))
        ->assertOk()
        ->assertSee('10.0.0.1')
        ->assertDontSee('10.0.0.9')
        ->assertSee('Locked Larry')
        ->assertDontSee('Free Fran');
});

it('unblocks IPs and unlocks accounts by token, and refuses forged tokens', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.security.read', 'authman.security.update'));
    $ip = BlockedIp::query()->where('ip_address', '10.0.0.1')->firstOrFail();
    $user = User::query()->where('email', 'locked@example.test')->firstOrFail();

    Livewire::test('authman::admin.blocked-access')->call('unblockIp', 'forged')->call('unlockUser', 'forged');
    expect(BlockedIp::query()->where('ip_address', '10.0.0.1')->exists())->toBeTrue()
        ->and($user->fresh()->lockedUntil())->not->toBeNull();

    Livewire::test('authman::admin.blocked-access')->call('unblockIp', $ip->delete_token)->call('unlockUser', $user->delete_token);

    expect(BlockedIp::query()->where('ip_address', '10.0.0.1')->exists())->toBeFalse()
        ->and($user->fresh()->lockedUntil())->toBeNull();
});

it('needs authman.security.update to unblock', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.security.read'));
    $ip = BlockedIp::query()->where('ip_address', '10.0.0.1')->firstOrFail();

    Livewire::test('authman::admin.blocked-access')->call('unblockIp', $ip->delete_token)->assertForbidden();
});
