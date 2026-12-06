<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use LogicException;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Enums\LoginChannel;
use VmEngine\Authman\Enums\LoginFailureReason;

/**
 * Fortify's authenticateUsing callback. Finds the user by email (or username), applies the
 * lockout rules and records every failure. The result is memoised on the request, because
 * Fortify's pipeline calls the callback from several steps.
 */
final class CredentialResolver
{
    public const ATTRIBUTE = 'authman.user';

    public function __construct(
        private readonly Lockout $lockout,
        private readonly AttemptRecorder $recorder,
        private readonly Hasher $hasher,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(Request $request): AuthmanUser
    {
        $cached = $request->attributes->get(self::ATTRIBUTE);

        if ($cached instanceof AuthmanUser) {
            return $cached;
        }

        $field = Fortify::username();
        $login = trim((string) $request->input($field));
        $user = $this->findUser($login);

        $seconds = $this->lockout->secondsUntilLoginAllowed($user, $login);

        if ($seconds !== null) {
            $this->recorder->failure($request, LoginChannel::Web, LoginFailureReason::Locked, $user, $login);

            throw ValidationException::withMessages([$field => self::lockoutMessage($seconds)]);
        }

        $password = (string) $request->input('password');

        if ($user === null || ! $this->hasher->check($password, $user->getAuthPassword())) {
            if ($user === null) {
                // Same cost as a real check, so response time doesn't reveal unknown logins.
                $this->hasher->make($password);
            }

            $this->recorder->failure($request, LoginChannel::Web, LoginFailureReason::InvalidCredentials, $user, $login);
            $this->lockout->recordFailedLogin($user, $login);
            $this->lockout->recordIpFailure((string) $request->ip());

            $left = $this->lockout->warningAttemptsLeft($user, $login);

            throw ValidationException::withMessages([$field => $left === null
                ? __('auth.failed')
                : __('auth.failed').' '.trans_choice('authman::authman.attempts_left', $left, ['count' => $left])]);
        }

        if (! $user->isActive()) {
            $this->recorder->failure($request, LoginChannel::Web, LoginFailureReason::Inactive, $user, $login);

            throw ValidationException::withMessages([$field => __('authman::authman.inactive')]);
        }

        $request->attributes->set(self::ATTRIBUTE, $user);

        return $user;
    }

    public static function lockoutMessage(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return trans_choice('authman::authman.lockout', $minutes, ['minutes' => $minutes]);
    }

    private function findUser(string $login): ?AuthmanUser
    {
        if ($login === '') {
            return null;
        }

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');
        $query = $model::query()->where('email', $login);

        if (config('authman.username.enabled')) {
            $query->orWhere('username', $login);
        }

        $user = $query->first();

        if ($user !== null && ! $user instanceof AuthmanUser) {
            throw new LogicException($model.' must implement '.AuthmanUser::class.' (use the HasAuthman trait).');
        }

        return $user;
    }
}
