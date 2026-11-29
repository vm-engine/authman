<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use VmEngine\Authman\Models\Invitation;
use VmEngine\Authman\Support\Users;

it('adds deleted_at to users and an invitations table', function (): void {
    expect(Schema::hasColumn('users', 'deleted_at'))->toBeTrue()
        ->and(Schema::hasColumns('invitations', ['user_id', 'token_hash', 'expires_at', 'accepted_at']))->toBeTrue();
});

it('knows pending invitations', function (): void {
    $user = makeUser();
    expect($user->hasPendingInvitation())->toBeFalse();

    Invitation::query()->create(['user_id' => $user->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->subMinute()]);
    expect($user->hasPendingInvitation())->toBeFalse();

    Invitation::query()->create(['user_id' => $user->id, 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addHour()]);
    expect($user->hasPendingInvitation())->toBeTrue()
        ->and(Invitation::query()->pending()->count())->toBe(1);
});

it('finds users by key and by delete token, deleted ones only when asked', function (): void {
    $user = makeUser();
    $token = $user->delete_token;

    expect(Users::find($user->id)?->is($user))->toBeTrue()
        ->and(Users::fromToken($token)?->is($user))->toBeTrue()
        ->and(Users::fromToken('forged'))->toBeNull()
        ->and(Users::softDeletes())->toBeTrue();

    $user->delete();

    expect(Users::find($user->id))->toBeNull()
        ->and(Users::fromToken($token))->toBeNull()
        ->and(Users::fromToken($token, onlyDeleted: true)?->is($user))->toBeTrue()
        ->and(Users::find($user->id, onlyDeleted: true)?->is($user))->toBeTrue();
});

it('makes super admins for tests', function (): void {
    expect(makeSuperAdmin(['email' => 'root@example.test'])->isSuperAdmin())->toBeTrue();
});
