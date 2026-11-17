<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username')->nullable()->unique();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('blocked_until')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_changed_at')->nullable();
            $table->unsignedSmallInteger('password_expiry_days')->nullable();
            $table->boolean('email_otp_enabled')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_2fa_at')->nullable();
            $table->string('pending_email')->nullable();
            $table->string('avatar_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['username']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'username', 'status', 'blocked_until', 'must_change_password', 'password_changed_at',
                'password_expiry_days', 'email_otp_enabled', 'last_login_at', 'last_2fa_at', 'pending_email', 'avatar_path',
            ]);
        });
    }
};
