<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

const USERS_COLUMNS_MIGRATION = '2026_11_17_000001_add_authman_columns_to_users_table.php';

/**
 * @return array<string, array{string}>
 */
function authmanMigrationFiles(): array
{
    $files = [];

    foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $file) {
        $files[basename($file)] = [$file];
    }

    return $files;
}

test('every authman migration can run up twice and down twice', function (string $file) {
    $migration = require $file;

    $migration->up();
    $migration->up();
    $migration->down();
    $migration->down();

    expect(true)->toBeTrue();
})->with(authmanMigrationFiles());

test('users columns migration skips columns the host already owns', function () {
    $migration = require dirname(__DIR__, 2).'/database/migrations/'.USERS_COLUMNS_MIGRATION;

    $migration->down();

    // The host (Searah) owns must_change_password, so down() leaves it in place.
    expect(Schema::hasColumn('users', 'must_change_password'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'username'))->toBeFalse();

    $migration->up();

    expect(Schema::hasColumns('users', ['username', 'status', 'must_change_password', 'avatar_path']))->toBeTrue()
        ->and(Schema::hasIndex('users', 'users_username_unique'))->toBeTrue()
        ->and(Schema::hasIndex('users', 'users_status_index'))->toBeTrue();
});

test('users columns migration adds only the columns that are missing', function () {
    $migration = require dirname(__DIR__, 2).'/database/migrations/'.USERS_COLUMNS_MIGRATION;

    $migration->down();
    Schema::table('users', fn ($table) => $table->string('avatar_path')->nullable());

    $migration->up();

    expect(Schema::hasColumns('users', ['username', 'status', 'blocked_until', 'avatar_path']))->toBeTrue();
});
