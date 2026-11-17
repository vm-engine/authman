<?php

declare(strict_types=1);

namespace VmEngine\Authman\Fortify;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use LogicException;
use VmEngine\Authman\Contracts\AuthmanUser;

final class ResetUserPassword implements ResetsUserPasswords
{
    /**
     * Proving the mailbox also lifts an account lock.
     *
     * @param  array<string, mixed>  $input
     */
    public function reset(mixed $user, array $input): void
    {
        Validator::make($input, ['password' => ['required', 'string', Password::default(), 'confirmed']])->validate();

        if (! $user instanceof AuthmanUser) {
            throw new LogicException('The user model must implement '.AuthmanUser::class.'.');
        }

        $user->changePassword((string) $input['password']);
        $user->lockUntil(null);
    }
}
