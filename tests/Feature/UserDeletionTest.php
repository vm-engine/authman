<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use VmEngine\Authman\Events\UserDeleted;
use VmEngine\Authman\Models\Passkey;
use VmEngine\Authman\Support\UserDeletion;
use VmEngine\Authman\Support\Users;
use VmEngine\Authman\Tests\Fixtures\PlainUser;
use VmEngine\Authman\Tests\Fixtures\User;

it('moves a user to the trash, frees their email and username, and signs them out', function (): void {
    Event::fake([UserDeleted::class]);
    $ada = makeUser(['username' => 'ada', 'remember_token' => 'remember-me']);
    $passkey = new Passkey;
    $passkey->forceFill(['user_id' => $ada->id, 'name' => 'Laptop', 'credential_id' => 'cred-ada', 'credential' => ['aaguid' => null]])->save();

    app(UserDeletion::class)->delete($ada);

    $trashed = Users::find($ada->id, onlyDeleted: true);
    expect($trashed?->email)->toMatch('/^deleted_[a-z0-9]{6}_ada@example\.test$/')
        ->and($trashed?->username)->toMatch('/^ada_deleted_[a-z0-9]{6}$/')
        ->and($trashed?->remember_token)->toBeNull()
        ->and(Passkey::query()->where('user_id', $ada->id)->exists())->toBeFalse()
        ->and(Users::find($ada->id))->toBeNull();

    makeUser(['username' => 'ada']); // same email and username, free again
    Event::assertDispatched(UserDeleted::class, fn (UserDeleted $event): bool => ! $event->permanent);
});

it('restores the original email and username, unless someone took them', function (): void {
    $ada = makeUser(['username' => 'ada']);
    app(UserDeletion::class)->delete($ada);

    expect(app(UserDeletion::class)->restore(Users::find($ada->id, onlyDeleted: true)))->toBeNull()
        ->and(Users::find($ada->id)?->only(['email', 'username']))->toBe(['email' => 'ada@example.test', 'username' => 'ada']);

    app(UserDeletion::class)->delete(Users::find($ada->id));
    makeUser(['email' => 'ada@example.test', 'username' => 'someone']);

    expect(app(UserDeletion::class)->restore(Users::find($ada->id, onlyDeleted: true)))->toBe('authman::authman.user_restore_taken')
        ->and(Users::find($ada->id))->toBeNull();
});

it('refuses to delete for good while a restricting foreign key points at the user', function (): void {
    Schema::create('orders', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
    });
    Schema::create('notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
    });
    $ada = makeUser();
    DB::table('orders')->insert(['user_id' => $ada->id]);
    DB::table('notes')->insert(['user_id' => $ada->id]);

    expect(app(UserDeletion::class)->forceDelete($ada))->toBe(['orders.user_id'])
        ->and(User::query()->whereKey($ada->id)->exists())->toBeTrue();

    DB::table('orders')->delete();

    expect(app(UserDeletion::class)->forceDelete($ada))->toBe([])
        ->and(User::withTrashed()->whereKey($ada->id)->exists())->toBeFalse();
});

it('removes the avatar file and announces a permanent delete', function (): void {
    Storage::fake('public');
    Event::fake([UserDeleted::class]);
    Storage::disk('public')->put('avatars/ada.png', 'png');
    $ada = makeUser(['avatar_path' => 'avatars/ada.png']);

    app(UserDeletion::class)->forceDelete($ada);

    Storage::disk('public')->assertMissing('avatars/ada.png');
    Event::assertDispatched(UserDeleted::class, fn (UserDeleted $event): bool => $event->permanent);
});

it('works without SoftDeletes: no trash, delete is permanent', function (): void {
    config(['auth.providers.users.model' => PlainUser::class]);
    $ada = PlainUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => 'password']);

    expect(Users::softDeletes())->toBeFalse()
        ->and(fn () => app(UserDeletion::class)->delete($ada))->toThrow(LogicException::class)
        ->and(app(UserDeletion::class)->forceDelete($ada))->toBe([])
        ->and(PlainUser::query()->whereKey($ada->id)->exists())->toBeFalse();
});
