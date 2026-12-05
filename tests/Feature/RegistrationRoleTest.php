<?php

declare(strict_types=1);

use VmEngine\Authman\Fortify\CreateNewUser;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Tests\Fixtures\User;

/**
 * @return array<string, string>
 */
function newUserInput(): array
{
    return [
        'name' => 'Grace Hopper', 'email' => 'grace@example.test',
        'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
    ];
}

it('gives a new user the configured registration role', function (): void {
    Role::query()->create(['name' => 'Member', 'slug' => 'member']);
    config(['authman.registration.role' => 'member']);

    $this->post(route('register.store'), newUserInput())->assertRedirect('/dashboard');

    $user = User::query()->where('email', 'grace@example.test')->firstOrFail();
    expect($user->hasRole('member'))->toBeTrue();
});

it('assigns no role when none is configured', function (): void {
    $this->post(route('register.store'), newUserInput());

    $user = User::query()->where('email', 'grace@example.test')->firstOrFail();
    expect($user->roles()->count())->toBe(0);
});

it('fails loudly and creates no user when the registration role does not exist', function (): void {
    config(['authman.registration.role' => 'missing']);

    expect(fn () => app(CreateNewUser::class)->create(newUserInput()))
        ->toThrow(RuntimeException::class, "'missing'");

    expect(User::query()->where('email', 'grace@example.test')->exists())->toBeFalse();
});
