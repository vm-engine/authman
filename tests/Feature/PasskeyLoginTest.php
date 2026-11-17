<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Laravel\Passkeys\Passkeys;
use VmEngine\Authman\Enums\AccountStatus;
use VmEngine\Authman\Enums\LoginFailureReason;
use VmEngine\Authman\Models\BlockedIp;
use VmEngine\Authman\Models\LoginAttempt;
use VmEngine\Authman\Models\Passkey;

function makePasskey(int $userId, string $credentialId = 'credential-1'): Passkey
{
    $passkey = new Passkey;
    $passkey->forceFill(['user_id' => $userId, 'name' => 'Laptop', 'credential_id' => $credentialId, 'credential' => ['aaguid' => null]])->save();

    return $passkey;
}

it('uses authman\'s passkey model, which carries delete tokens', function (): void {
    $user = makeUser();
    makePasskey($user->id);

    $passkey = $user->passkeys()->first();

    expect(Passkeys::passkeyModel())->toBe(Passkey::class)
        ->and($passkey)->toBeInstanceOf(Passkey::class)
        ->and(Passkey::validateDeleteToken($passkey->delete_token))->toBe((string) $passkey->id);
});

it('refuses passkey login for inactive accounts', function (): void {
    $active = makeUser();
    $inactive = makeUser(['email' => 'off@example.test', 'status' => AccountStatus::Inactive]);

    expect(Passkeys::allowsLogin(Request::create('/'), makePasskey($active->id)))->toBeTrue()
        ->and(Passkeys::allowsLogin(Request::create('/'), makePasskey($inactive->id, 'credential-2')))->toBeFalse();
});

it('blocks passkey login from a blocked IP', function (): void {
    BlockedIp::query()->create(['ip_address' => '127.0.0.1', 'blocked_until' => now()->addHour(), 'reason' => 'too_many_failures']);

    $this->postJson(route('passkey.login'), [])->assertStatus(429);

    expect(LoginAttempt::query()->latest('id')->first()->failure_reason)->toBe(LoginFailureReason::IpBlocked);
});

it('records a failed passkey login', function (): void {
    $this->postJson(route('passkey.login'), ['credential' => 'nope'])->assertStatus(422);

    expect(LoginAttempt::query()->latest('id')->first()->failure_reason)->toBe(LoginFailureReason::PasskeyFailed);
});
