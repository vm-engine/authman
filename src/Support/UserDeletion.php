<?php

declare(strict_types=1);

namespace VmEngine\Authman\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use VmEngine\Authman\Contracts\AuthmanUser;
use VmEngine\Authman\Events\UserDeleted;

/**
 * Deleting users. delete() moves a user to the trash and renames their email and username,
 * keeping the originals inside the new values, so both can be reused at once; restore()
 * renames them back. forceDelete() refuses while a restricting foreign key points at the user.
 */
final class UserDeletion
{
    public function delete(Model&AuthmanUser $user): void
    {
        if (! Users::softDeletes()) {
            throw new LogicException('The user model has no SoftDeletes, so there is no trash: use forceDelete().');
        }

        $suffix = Str::lower(Str::random(6));
        $username = $user->getAttribute('username');

        DB::transaction(function () use ($user, $suffix, $username): void {
            $user->forceFill([
                'email' => 'deleted_'.$suffix.'_'.$user->getAttribute('email'),
                'username' => is_string($username) ? $username.'_deleted_'.$suffix : null,
                'pending_email' => null,
                'remember_token' => null,
            ])->save();
            $this->signOutEverywhere($user);
            $user->delete();
        });

        UserDeleted::dispatch($user, false);
    }

    /**
     * @return string|null translation key of the refusal, or null once restored
     */
    public function restore(Model&AuthmanUser $user): ?string
    {
        $email = $this->original((string) $user->getAttribute('email'), '/^deleted_[a-z0-9]{6}_(.+)$/s');
        $username = $user->getAttribute('username');
        $username = is_string($username) ? $this->original($username, '/^(.+)_deleted_[a-z0-9]{6}$/s') : null;

        $taken = Users::query()
            ->where(fn ($query) => $query->where('email', $email)->when($username !== null, fn ($query) => $query->orWhere('username', $username)))
            ->exists();

        if ($taken) {
            return 'authman::authman.user_restore_taken';
        }

        DB::transaction(function () use ($user, $email, $username): void {
            $user->forceFill(['email' => $email, 'username' => $username]);

            if (method_exists($user, 'restore')) {
                $user->restore(); // saves the renamed values with deleted_at cleared
            }
        });

        return null;
    }

    /**
     * Columns whose foreign key to the users table would block deleting this user, as
     * "table.column". Cascading and set-null keys don't block.
     *
     * ponytail: scans every table's keys on each call; cache per request if it ever shows up.
     *
     * @return list<string>
     */
    public function blockingReferences(Model&AuthmanUser $user): array
    {
        $usersTable = $user->getTable();
        $blocking = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] !== $usersTable || in_array($key['on_delete'], ['cascade', 'set null'], true)) {
                    continue;
                }

                foreach ($key['columns'] as $column) {
                    if (DB::table($table)->where($column, $user->getKey())->exists()) {
                        $blocking[] = $table.'.'.$column;
                    }
                }
            }
        }

        return array_values(array_unique($blocking));
    }

    /**
     * Delete for good. Returns the blocking references instead when there are any.
     *
     * @return list<string>
     */
    public function forceDelete(Model&AuthmanUser $user): array
    {
        $blocking = $this->blockingReferences($user);

        if ($blocking !== []) {
            return $blocking;
        }

        $avatar = $user->getAttribute('avatar_path');

        DB::transaction(function () use ($user): void {
            $this->signOutEverywhere($user);

            if (method_exists($user, 'forceDelete')) {
                $user->forceDelete();
            } else {
                $user->delete();
            }
        });

        if (is_string($avatar)) {
            Storage::disk((string) config('authman.avatar.disk', 'public'))->delete($avatar);
        }

        UserDeleted::dispatch($user, true);

        return [];
    }

    private function original(string $value, string $pattern): string
    {
        return preg_match($pattern, $value, $match) === 1 ? $match[1] : $value;
    }

    private function signOutEverywhere(Model&AuthmanUser $user): void
    {
        if (method_exists($user, 'passkeys')) {
            $user->passkeys()->delete();
        }

        // Other session drivers can't be searched by user; a deleted user no longer resolves
        // from their session, so they're signed out on their next request anyway.
        if (config('session.driver') === 'database') {
            $connection = config('session.connection');

            DB::connection(is_string($connection) ? $connection : null)
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }
    }
}
