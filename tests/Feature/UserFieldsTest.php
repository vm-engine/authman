<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use VmEngine\Authman\Support\UserFields;
use VmEngine\Authman\Tests\Fixtures\Department;
use VmEngine\Authman\Tests\Fixtures\NicknameSection;

beforeEach(function (): void {
    Schema::table('users', function (Blueprint $table): void {
        $table->string('phone')->nullable();
        $table->string('department')->nullable();
    });
    Schema::create('user_nicknames', function (Blueprint $table): void {
        $table->foreignId('user_id')->primary();
        $table->string('nickname');
    });
    config([
        'authman.user_fields' => [
            'phone' => ['label' => 'Phone', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:30'], 'on' => ['admin', 'profile']],
            'department' => ['type' => 'select', 'options' => ['it' => 'IT', 'hr' => 'HR'], 'rules' => ['nullable', 'in:it,hr'], 'list' => true],
        ],
        'authman.user_sections' => [NicknameSection::class => ['admin', 'profile']],
    ]);
    NicknameSection::$fail = false;
});

it('normalises declared fields per screen', function (): void {
    $fields = app(UserFields::class);

    expect(array_keys($fields->fields('profile')))->toBe(['phone'])
        ->and(array_keys($fields->fields('admin')))->toBe(['phone', 'department'])
        ->and($fields->fields('admin')['department'])->toMatchArray([
            'label' => 'Department',
            'options' => [['value' => 'it', 'label' => 'IT'], ['value' => 'hr', 'label' => 'HR']],
            'list' => true,
        ])
        ->and(array_keys($fields->listed()))->toBe(['department'])
        ->and($fields->sections('profile'))->toHaveCount(1)
        ->and($fields->display($fields->listed()['department'], 'hr'))->toBe('HR');
});

it('refuses an unknown field type', function (): void {
    config(['authman.user_fields' => ['x' => ['type' => 'colour']]]);

    app(UserFields::class)->fields('admin');
})->throws(InvalidArgumentException::class, 'unknown type');

it('shows profile fields on the profile page, validates and saves them with the section', function (): void {
    $user = makeUser();
    $this->actingAs($user);

    $this->get(route('profile.edit'))->assertOk()->assertSee('Phone')->assertDontSee('Department')->assertSee('Nickname');

    Livewire::test('authman::profile')->set('fields.phone', str_repeat('9', 31))->call('save')->assertHasErrors('fields.phone');

    Livewire::test('authman::profile')
        ->set('fields.phone', '+62 812')
        ->set('extra.nickname', 'Countess')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->phone)->toBe('+62 812')
        ->and(DB::table('user_nicknames')->where('user_id', $user->id)->value('nickname'))->toBe('Countess');

    Livewire::test('authman::profile')->assertSet('fields.phone', '+62 812')->assertSet('extra.nickname', 'Countess');
});

it('rolls the profile save back when a section fails', function (): void {
    $user = makeUser(['name' => 'Ada']);
    $this->actingAs($user);
    NicknameSection::$fail = true;

    expect(fn () => Livewire::test('authman::profile')->set('name', 'Countess Ada')->set('fields.phone', '1')->call('save'))
        ->toThrow(RuntimeException::class);

    expect($user->fresh()->name)->toBe('Ada')
        ->and($user->fresh()->phone)->toBeNull();
});

it('reads a field whose model attribute is a backed enum', function (): void {
    $user = makeUser();
    $user->mergeCasts(['department' => Department::class]);
    $user->setAttribute('department', 'hr');

    $fields = app(UserFields::class);

    expect($user->getAttribute('department'))->toBe(Department::Hr)
        ->and($fields->values('admin', $user)['department'])->toBe('hr')
        ->and($fields->display($fields->fields('admin')['department'], $user->getAttribute('department')))->toBe('HR');
});

it('translates field labels and option labels', function (): void {
    app('translator')->addLines(['*.Phone' => 'Telepon', '*.IT' => 'Teknologi', '*.Department' => 'Bagian'], 'id', '*');
    app()->setLocale('id');

    $fields = app(UserFields::class)->fields('admin');

    expect($fields['phone']['label'])->toBe('Telepon')
        ->and($fields['department']['label'])->toBe('Bagian')
        ->and($fields['department']['options'][0])->toBe(['value' => 'it', 'label' => 'Teknologi'])
        ->and(app(UserFields::class)->attributes('admin')['fields.phone'])->toBe('Telepon');
});
