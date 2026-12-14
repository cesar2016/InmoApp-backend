<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_login_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('last_login_at')->nullable()->after('banned_at');
            });
        }

        if (! Schema::hasColumn('users', 'last_active_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('last_active_at')->nullable()->after('last_login_at');
            });
        }

        // Backfill inicial desde tokens Sanctum activos para no perder el histórico reciente
        if (Schema::hasTable('personal_access_tokens')) {
            $tokensByUser = DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->selectRaw('tokenable_id, MAX(created_at) as last_login_at, MAX(last_used_at) as last_used_at')
                ->groupBy('tokenable_id')
                ->get();

            foreach ($tokensByUser as $row) {
                $lastLogin = $row->last_login_at;
                $lastActive = $row->last_used_at && (! $lastLogin || $row->last_used_at > $lastLogin)
                    ? $row->last_used_at
                    : $lastLogin;

                if ($lastLogin || $lastActive) {
                    DB::table('users')
                        ->where('id', $row->tokenable_id)
                        ->whereNull('last_login_at')
                        ->update([
                            'last_login_at' => $lastLogin,
                            'last_active_at' => $lastActive,
                        ]);
                }
            }
        }
    }

    public function down(): void
    {
        $columnsToDrop = array_values(array_filter(
            ['last_login_at', 'last_active_at'],
            fn (string $column) => Schema::hasColumn('users', $column)
        ));

        if ($columnsToDrop !== []) {
            Schema::table('users', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }
};
