<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Events\IpBlocked;
use VmEngine\Authman\Events\LoginFailed;
use VmEngine\Authman\Events\UserLocked;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Support\AttemptRecorder;
use VmEngine\Authman\Support\Lockout;

it('locks an account after max_attempts failures and unlocks it when the time is up', function (): void {
    Event::fake([UserLocked::class]);
    $user = makeUser();
    $lockout = app(Lockout::class);

    foreach (range(1, 4) as $_) {
        $lockout->recordFailedLogin($user, 'ada@example.test');
    }
    expect($lockout->secondsUntilLoginAllowed($user->fresh(), 'ada@example.test'))->toBeNull();

    $lockout->recordFailedLogin($user, 'ada@example.test');
    expect($lockout->secondsUntilLoginAllowed($user->fresh(), 'ada@example.test'))->toBeGreaterThan(14 * 60);
    Event::assertDispatched(UserLocked::class);

    $this->travel(16)->minutes();
    expect($lockout->secondsUntilLoginAllowed($user->fresh(), 'ada@example.test'))->toBeNull();
});

it('locks an unknown login the same way, ignoring case and spaces', function (): void {
    $lockout = app(Lockout::class);

    foreach (range(1, 5) as $_) {
        $lockout->recordFailedLogin(null, 'Nobody@Example.test');
    }

    expect($lockout->secondsUntilLoginAllowed(null, 'nobody@example.test '))->toBeGreaterThan(14 * 60);
});

it('clears the counters and the lock', function (): void {
    $user = makeUser();
    $lockout = app(Lockout::class);
    foreach (range(1, 5) as $_) {
        $lockout->recordFailedLogin($user, 'ada@example.test');
    }

    $lockout->clearLogin($user->fresh(), 'ada@example.test');

    expect($user->fresh()->lockedUntil())->toBeNull();
    $lockout->recordFailedLogin($user->fresh(), 'ada@example.test');
    expect($user->fresh()->lockedUntil())->toBeNull();
});

it('blocks an IP after ip_max_attempts failures, persists it and unblocks it', function (): void {
    Event::fake([IpBlocked::class]);
    $lockout = app(Lockout::class);

    foreach (range(1, 19) as $_) {
        $lockout->recordIpFailure('10.0.0.9');
    }
    expect($lockout->secondsUntilIpAllowed('10.0.0.9'))->toBeNull();

    $lockout->recordIpFailure('10.0.0.9');
    expect(BlockedIp::query()->where('ip_address', '10.0.0.9')->exists())->toBeTrue()
        ->and($lockout->secondsUntilIpAllowed('10.0.0.9'))->toBeGreaterThan(59 * 60);
    Event::assertDispatched(IpBlocked::class, fn (IpBlocked $event): bool => $event->ip === '10.0.0.9');

    expect($lockout->unblockIp('10.0.0.9'))->toBeTrue()
        ->and($lockout->secondsUntilIpAllowed('10.0.0.9'))->toBeNull();
});

it('lets an IP block expire', function (): void {
    BlockedIp::query()->create(['ip_address' => '10.0.0.8', 'blocked_until' => now()->addMinutes(5), 'reason' => 'too_many_failures']);

    $this->travel(6)->minutes();

    expect(app(Lockout::class)->secondsUntilIpAllowed('10.0.0.8'))->toBeNull();
});

it('records attempts and fires LoginFailed', function (): void {
    Event::fake([LoginFailed::class]);
    $user = makeUser();
    $request = Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '10.1.1.1', 'HTTP_USER_AGENT' => 'Pest']);

    app(AttemptRecorder::class)->failure($request, LoginChannel::Web, LoginFailureReason::InvalidCredentials, $user, 'ada@example.test');
    app(AttemptRecorder::class)->success($request, LoginChannel::Web, $user);

    $attempts = LoginAttempt::query()->orderBy('id')->get();
    expect($attempts)->toHaveCount(2)
        ->and($attempts[0]->succeeded)->toBeFalse()
        ->and($attempts[0]->failure_reason)->toBe(LoginFailureReason::InvalidCredentials)
        ->and($attempts[0]->ip_address)->toBe('10.1.1.1')
        ->and($attempts[1]->succeeded)->toBeTrue()
        ->and($attempts[1]->channel)->toBe(LoginChannel::Web);
    Event::assertDispatched(LoginFailed::class, fn (LoginFailed $event): bool => $event->reason === LoginFailureReason::InvalidCredentials);
});
