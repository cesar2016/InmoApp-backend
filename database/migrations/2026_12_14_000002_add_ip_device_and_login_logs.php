<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_login_ip')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            });
        }

        if (! Schema::hasColumn('users', 'last_login_user_agent')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('last_login_user_agent')->nullable()->after('last_login_ip');
            });
        }

        if (! Schema::hasColumn('users', 'last_active_ip')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('last_active_ip', 45)->nullable()->after('last_active_at');
            });
        }

        if (! Schema::hasColumn('users', 'last_active_user_agent')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('last_active_user_agent')->nullable()->after('last_active_ip');
            });
        }

        if (! Schema::hasTable('user_login_logs')) {
            Schema::create('user_login_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_id')->nullable()->constrained('agencies')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamp('logged_in_at');

                $table->index(['agency_id', 'logged_in_at']);
                $table->index(['user_id', 'logged_in_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_logs');

        $columnsToDrop = array_values(array_filter(
            ['last_login_ip', 'last_login_user_agent', 'last_active_ip', 'last_active_user_agent'],
            fn (string $column) => Schema::hasColumn('users', $column)
        ));

        if ($columnsToDrop !== []) {
            Schema::table('users', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }
};
