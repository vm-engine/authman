<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columns this migration owns, besides must_change_password (see down()).
     *
     * @var list<string>
     */
    private const OWNED_COLUMNS = [
        'username', 'status', 'blocked_until', 'password_changed_at', 'password_expiry_days',
        'email_otp_enabled', 'last_login_at', 'last_2fa_at', 'pending_email', 'avatar_path',
    ];

    public function up(): void
    {
        // A host may already have some of these columns (Searah has must_change_password):
        // each one is added only when it is missing.
        $columns = [
            'username' => fn (Blueprint $table) => $table->string('username')->nullable(),
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('active'),
            'blocked_until' => fn (Blueprint $table) => $table->timestamp('blocked_until')->nullable(),
            'must_change_password' => fn (Blueprint $table) => $table->boolean('must_change_password')->default(false),
            'password_changed_at' => fn (Blueprint $table) => $table->timestamp('password_changed_at')->nullable(),
            'password_expiry_days' => fn (Blueprint $table) => $table->unsignedSmallInteger('password_expiry_days')->nullable(),
            'email_otp_enabled' => fn (Blueprint $table) => $table->boolean('email_otp_enabled')->default(false),
            'last_login_at' => fn (Blueprint $table) => $table->timestamp('last_login_at')->nullable(),
            'last_2fa_at' => fn (Blueprint $table) => $table->timestamp('last_2fa_at')->nullable(),
            'pending_email' => fn (Blueprint $table) => $table->string('pending_email')->nullable(),
            'avatar_path' => fn (Blueprint $table) => $table->string('avatar_path')->nullable(),
        ];

        foreach ($columns as $name => $define) {
            if (! Schema::hasColumn('users', $name)) {
                Schema::table('users', fn (Blueprint $table) => $define($table));
            }
        }

        if (! Schema::hasIndex('users', 'users_username_unique')) {
            Schema::table('users', fn (Blueprint $table) => $table->unique('username'));
        }

        if (! Schema::hasIndex('users', 'users_status_index')) {
            Schema::table('users', fn (Blueprint $table) => $table->index('status'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('users', 'users_username_unique')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropUnique('users_username_unique'));
        }

        if (Schema::hasIndex('users', 'users_status_index')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropIndex('users_status_index'));
        }

        // must_change_password stays: the host may own that column (Searah does).
        $drop = array_values(array_filter(
            self::OWNED_COLUMNS,
            fn (string $column): bool => Schema::hasColumn('users', $column),
        ));

        if ($drop !== []) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($drop));
        }
    }
};
