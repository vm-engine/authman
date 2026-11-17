<?php

declare(strict_types=1);

use HosseinHezami\PermissionManager\Models\Role;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use VmEngine\Authman\Models\Passkey;

function passkeyFor(int $userId, string $credentialId): Passkey
{
    $passkey = new Passkey;
    $passkey->forceFill(['user_id' => $userId, 'name' => 'Laptop '.$credentialId, 'credential_id' => $credentialId, 'credential' => ['aaguid' => null]])->save();

    return $passkey;
}

it('asks for the password first, then shows the security screen', function (): void {
    $this->actingAs(makeUser());

    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk();
});

it('changes the password only with the current one', function (): void {
    $user = makeUser();
    $this->actingAs($user);

    Livewire::test('authman::security')
        ->set('current_password', 'wrong')->set('password', 'Brand-new-pass-1')->set('password_confirmation', 'Brand-new-pass-1')
        ->call('updatePassword')->assertHasErrors('current_password');

    Livewire::test('authman::security')
        ->set('current_password', 'password')->set('password', 'Brand-new-pass-1')->set('password_confirmation', 'Brand-new-pass-1')
        ->call('updatePassword')->assertHasNoErrors();

    expect(Hash::check('Brand-new-pass-1', $user->fresh()->password))->toBeTrue();
});

it('lists passkeys by delete token and never by id', function (): void {
    $user = makeUser();
    $passkey = passkeyFor($user->id, 'cred-a');
    $this->actingAs($user);

    $component = Livewire::test('authman::security');

    $listed = $component->get('passkeys')[0];
    expect($listed)->not->toHaveKey('id')
        ->and(Passkey::validateDeleteToken($listed['token']))->toBe((string) $passkey->id);
});

it('removes a passkey by token, and refuses invalid tokens and other people\'s passkeys', function (): void {
    $user = makeUser();
    $mine = passkeyFor($user->id, 'cred-mine');
    $theirs = passkeyFor(makeUser(['email' => 'eve@example.test'])->id, 'cred-theirs');
    $this->actingAs($user);

    Livewire::test('authman::security')->call('removePasskey', 'forged-token');
    Livewire::test('authman::security')->call('removePasskey', $theirs->fresh()->delete_token);
    expect(Passkey::query()->count())->toBe(2);

    Livewire::test('authman::security')->call('removePasskey', $mine->fresh()->delete_token);
    expect(Passkey::query()->whereKey($mine->id)->exists())->toBeFalse()
        ->and(Passkey::query()->whereKey($theirs->id)->exists())->toBeTrue();
});

it('turns email codes on and off, and shows when a role requires them', function (): void {
    $user = makeUser();
    $this->actingAs($user);

    Livewire::test('authman::security')->set('emailOtpEnabled', true);
    expect($user->fresh()->email_otp_enabled)->toBeTrue();

    Livewire::test('authman::security')->set('emailOtpEnabled', false);
    expect($user->fresh()->email_otp_enabled)->toBeFalse();

    Role::query()->create(['name' => 'Super Admin', 'slug' => 'super-admin']);
    $user->assignRole('super-admin');
    Livewire::test('authman::security')->assertSet('emailOtpRequired', true)->assertSet('emailOtpEnabled', true);
});

it('disables the authenticator app', function (): void {
    $user = makeUser();
    $user->forceFill(['two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user->fresh());

    Livewire::test('authman::security')->assertSet('twoFactorEnabled', true)->call('disableTwoFactor')->assertSet('twoFactorEnabled', false);

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

it('offers a copy button for recovery codes', function (): void {
    $user = makeUser();
    $user->forceFill([
        'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-one', 'code-two'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $this->actingAs($user->fresh());

    Livewire::test('authman::recovery-codes', ['requiresConfirmation' => true])->assertSee(__('authman::authman.copy_codes'));
});
