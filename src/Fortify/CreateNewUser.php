<?php

declare(strict_types=1);

namespace VmEngine\Authman\Fortify;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use LogicException;
use VmEngine\Authman\Support\Recaptcha;

final class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly Recaptcha $recaptcha) {}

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

        /** @var array{name: string, email: string, password: string, username?: string|null} $validated */
        $validated = Validator::make($input, $rules)->validate();

        if ($this->recaptcha->enabled()
            && ! $this->recaptcha->verify((string) ($input['g-recaptcha-response'] ?? ''), (string) request()->ip())) {
            throw ValidationException::withMessages(['recaptcha' => __('authman::authman.recaptcha_failed')]);
        }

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
        ])->save();

        return $user;
    }
}
