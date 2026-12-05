<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('login_attempts', 'country_code')) {
            Schema::table('login_attempts', function (Blueprint $table): void {
                $table->char('country_code', 2)->nullable()->after('ip_address');
            });
        }

        if (! Schema::hasIndex('login_attempts', 'login_attempts_country_code_index')) {
            Schema::table('login_attempts', function (Blueprint $table): void {
                $table->index('country_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('login_attempts', 'login_attempts_country_code_index')) {
            Schema::table('login_attempts', function (Blueprint $table): void {
                $table->dropIndex('login_attempts_country_code_index');
            });
        }

        if (Schema::hasColumn('login_attempts', 'country_code')) {
            Schema::table('login_attempts', function (Blueprint $table): void {
                $table->dropColumn('country_code');
            });
        }
    }
};
