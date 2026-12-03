<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use LogicException;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Models\Role;

/**
 * The host's user model (auth.providers.users.model), for authman's admin screens.
 */
final class Users
{
    /**
     * @return class-string<Model>
     */
    public static function model(): string
    {
        $model = (string) config('auth.providers.users.model');

        if (! is_subclass_of($model, Model::class) || ! is_subclass_of($model, AuthmanUser::class)) {
            throw new LogicException($model.' must be an Eloquent model implementing '.AuthmanUser::class.' (use the HasAuthman trait).');
        }

        return $model;
    }

    public static function softDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive(self::model()), true);
    }

    /**
     * Users, or only deleted users.
     *
     * @return Builder<Model>
     */
    public static function query(bool $onlyDeleted = false): Builder
    {
        $model = self::model();
        $query = $model::query();

        if ($onlyDeleted) {
            $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull((new $model)->qualifyColumn('deleted_at'));
        }

        return $query;
    }

    public static function find(int|string $key, bool $onlyDeleted = false): (Model&AuthmanUser)|null
    {
        $user = self::query($onlyDeleted)->find($key);

        return $user instanceof AuthmanUser ? $user : null;
    }

    public static function fromToken(string $token, bool $onlyDeleted = false): (Model&AuthmanUser)|null
    {
        // WithDeleteToken (through HasAuthman) gives the model this static method.
        $validate = [self::model(), 'validateDeleteToken'];
        $key = is_callable($validate) ? $validate($token) : false;

        return is_int($key) || is_string($key) ? self::find($key, $onlyDeleted) : null;
    }

    /**
     * The signed-in admin.
     */
    public static function actor(): Model&AuthmanUser
    {
        $user = Auth::user();
        abort_unless($user instanceof Model && $user instanceof AuthmanUser, 403);

        return $user;
    }

    /**
     * Slugs of the roles $user holds, sorted.
     *
     * @return list<string>
     */
    public static function roleSlugs(Model $user): array
    {
        $slugs = array_map(strval(...), Role::query()
            ->whereHas('users', fn ($query) => $query->whereKey($user->getKey()))
            ->pluck('slug')
            ->all());
        sort($slugs);

        return $slugs;
    }
}
