<?php

declare(strict_types=1);

namespace VmEngine\Authman\Fortify;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use LogicException;
use RuntimeException;
use VmEngine\Authman\Models\Role;
use VmEngine\Authman\Support\Recaptcha;
use VmEngine\Authman\Support\UserFields;

final class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly Recaptcha $recaptcha, private readonly UserFields $userFields) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($model, 'email')],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ];

        if (config('authman.username.enabled')) {
            // alpha_dash keeps "@" out, so a username can never look like an email address.
            $rules['username'] = ['nullable', 'string', 'min:3', 'max:50', 'alpha_dash', Rule::unique($model, 'username')];
        }

        // The user_fields declared for 'register', validated under their own names.
        $extra = $this->userFields->fields('register');
        $attributes = [];

        foreach ($extra as $key => $field) {
            $rules[$key] = $field['rules'];
            $attributes[$key] = $field['label'];

            if ($field['type'] === 'switch') {
                $input[$key] = (bool) ($input[$key] ?? false);
            }
        }

        // Before validation: "email already taken" must not answer a bot that skipped the captcha.
        if ($this->recaptcha->enabled()
            && ! $this->recaptcha->verify((string) ($input['g-recaptcha-response'] ?? ''), (string) request()->ip())) {
            throw ValidationException::withMessages(['recaptcha' => __('authman::authman.recaptcha_failed')]);
        }

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($input, $rules, [], $attributes)->validate();

        // One transaction: a missing registration role must not leave a role-less user behind.
        return DB::transaction(function () use ($model, $validated, $extra): User {
            $user = new $model;

            // Fortify's CreatesNewUsers contract promises an Illuminate\Foundation\Auth\User.
            if (! $user instanceof User) {
                throw new LogicException($model.' must extend '.User::class.'.');
            }

            $user->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'username' => ($validated['username'] ?? null) ?: null,
                'password' => Hash::make($validated['password']),
                ...array_map(
                    static fn (mixed $value): mixed => $value === '' ? null : $value,
                    array_intersect_key($validated, $extra),
                ),
            ])->save();

            $role = config('authman.registration.role');

            if ($role !== null) {
                if (! method_exists($user, 'assignRole')) {
                    throw new LogicException($model." must use the permission manager's PermissionTrait to get a registration role.");
                }

                if (! Role::query()->where('slug', $role)->exists()) {
                    throw new RuntimeException("authman.registration.role '{$role}' does not exist: create the role first.");
                }

                $user->assignRole($role);
            }

            return $user;
        });
    }
}
