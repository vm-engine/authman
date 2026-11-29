<?php

declare(strict_types=1);

namespace VmEngine\Authman\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use VmEngine\Authman\Contracts\UserFormSection;

/**
 * A custom section keeping a nickname in its own table (user_nicknames). $fail makes save()
 * throw, to prove the surrounding transaction rolls back.
 */
class NicknameSection implements UserFormSection
{
    public static bool $fail = false;

    public function view(): string
    {
        return 'fixtures::nickname-section';
    }

    public function rules(?Authenticatable $user): array
    {
        return ['nickname' => ['nullable', 'string', 'max:20']];
    }

    public function fill(?Authenticatable $user): array
    {
        $nickname = $user === null ? null : DB::table('user_nicknames')->where('user_id', $user->getAuthIdentifier())->value('nickname');

        return ['nickname' => (string) $nickname];
    }

    public function save(Authenticatable $user, array $data): void
    {
        if (self::$fail) {
            throw new RuntimeException('Section failed.');
        }

        DB::table('user_nicknames')->updateOrInsert(['user_id' => $user->getAuthIdentifier()], ['nickname' => (string) ($data['nickname'] ?? '')]);
    }
}
