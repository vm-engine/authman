<?php

declare(strict_types=1);

use Livewire\Livewire;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\LoginAttempt;

function attempt(string $login, string $ip, LoginChannel $channel, ?LoginFailureReason $reason, string $when = 'now'): void
{
    $row = LoginAttempt::query()->create([
        'login' => $login, 'ip_address' => $ip, 'user_agent' => 'Pest', 'channel' => $channel,
        'succeeded' => $reason === null, 'failure_reason' => $reason,
    ]);
    $row->forceFill(['created_at' => now()->modify($when)])->save();
}

beforeEach(function (): void {
    attempt('ada@example.test', '10.0.0.1', LoginChannel::Web, null);
    attempt('ada@example.test', '10.0.0.1', LoginChannel::Web, LoginFailureReason::InvalidCredentials, '-3 days');
    attempt('grace@example.test', '10.0.0.2', LoginChannel::EmailOtp, LoginFailureReason::EmailOtpFailed);
});

it('needs authman.security.read', function (): void {
    $this->actingAs(grantAbilities(makeUser(), 'authman.access'));

    Livewire::test('authman::admin.sign-in-attempts')->assertForbidden();
});

it('lists and filters sign-in attempts', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.security.read'));

    $this->get(route('authman.admin.security.attempts'))->assertOk()->assertSee('grace@example.test');

    $component = Livewire::test('authman::admin.sign-in-attempts');
    expect($component->instance()->attempts->total())->toBe(3);

    expect($component->set('search', '10.0.0.2')->instance()->attempts->total())->toBe(1)
        ->and($component->set('search', '')->set('result', 'success')->instance()->attempts->total())->toBe(1)
        ->and($component->set('result', 'failure')->set('reason', 'email_otp_failed')->instance()->attempts->total())->toBe(1)
        ->and($component->set('reason', '')->set('result', '')->set('channel', 'web')->instance()->attempts->total())->toBe(2)
        ->and($component->set('from', now()->subDay()->toDateString())->instance()->attempts->total())->toBe(1);

    $component->call('clearFilters');
    expect($component->instance()->attempts->total())->toBe(3);
});

it('shows and filters by country', function (): void {
    $this->actingAs(grantAbilities(makeUser(['email' => 'admin@example.test']), 'authman.access', 'authman.security.read'));
    LoginAttempt::query()->where('ip_address', '10.0.0.2')->update(['country_code' => 'ID']);

    $component = Livewire::test('authman::admin.sign-in-attempts')->assertSee('Indonesia');

    expect($component->instance()->countries)->toBe([['value' => 'ID', 'label' => 'Indonesia']])
        ->and($component->set('country', 'ID')->instance()->attempts->total())->toBe(1);
});
