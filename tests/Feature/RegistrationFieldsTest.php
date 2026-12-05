<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use VmEngine\Authman\Tests\Fixtures\User;

beforeEach(function (): void {
    Schema::table('users', function (Blueprint $table): void {
        $table->string('phone')->nullable();
        $table->string('department')->nullable();
    });
    config(['authman.user_fields' => [
        'phone' => ['label' => 'Phone', 'type' => 'text', 'rules' => ['required', 'string', 'max:30'], 'on' => ['admin', 'register']],
        'department' => ['type' => 'select', 'options' => ['it' => 'IT', 'hr' => 'HR'], 'rules' => ['nullable', 'in:it,hr'], 'on' => ['admin', 'register']],
        'nickname' => ['type' => 'text', 'rules' => ['nullable', 'string'], 'on' => ['admin']],
    ]]);
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function registrationInput(array $extra = []): array
{
    return [
        'name' => 'Grace Hopper', 'email' => 'grace@example.test',
        'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
        ...$extra,
    ];
}

it('validates and saves the fields declared for registration', function (): void {
    $this->post(route('register.store'), registrationInput())->assertSessionHasErrors('phone');
    expect(User::query()->where('email', 'grace@example.test')->exists())->toBeFalse();

    $this->post(route('register.store'), registrationInput(['phone' => '0812', 'department' => 'hr']))
        ->assertRedirect('/dashboard');

    $user = User::query()->where('email', 'grace@example.test')->firstOrFail();
    expect($user->getAttribute('phone'))->toBe('0812')
        ->and($user->getAttribute('department'))->toBe('hr');
});

it('rejects a registration field value that breaks its rule', function (): void {
    $this->post(route('register.store'), registrationInput(['phone' => '0812', 'department' => 'ceo']))
        ->assertSessionHasErrors('department');
});

it('ignores fields that are not declared for registration', function (): void {
    $this->post(route('register.store'), registrationInput(['phone' => '0812', 'nickname' => 'Amazing Grace']));

    expect(User::query()->where('email', 'grace@example.test')->firstOrFail()->getAttribute('nickname'))->toBeNull();
});

it('renders registration fields as plain inputs and keeps old values after a failed submit', function (): void {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('name="phone"', false)
        ->assertSee('name="department"', false)
        ->assertDontSee('name="nickname"', false);

    $this->post(route('register.store'), registrationInput(['phone' => '0812', 'department' => 'ceo']));

    $this->get(route('register'))->assertSee('value="0812"', false);
});

it('lets the host render the registration fields itself', function (): void {
    config(['authman.registration.fields_view' => 'fixtures::register-fields']);

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('host-rendered fields')
        ->assertDontSee('name="phone"', false);
});
