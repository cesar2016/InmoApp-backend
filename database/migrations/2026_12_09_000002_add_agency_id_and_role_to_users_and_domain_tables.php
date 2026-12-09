<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DOMAIN_TABLES = [
        'owners',
        'tenants',
        'properties',
        'contracts',
        'guarantors',
        'payments',
        'maintenances',
        'liquidations',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'agency_id')) {
                $table->foreignId('agency_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('agencies')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role', 32)->default('agency_admin')->after('password');
            }
        });

        foreach (self::DOMAIN_TABLES as $tableName) {
            if (! Schema::hasColumn($tableName, 'agency_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('agency_id')->nullable()->after('id')->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::DOMAIN_TABLES as $tableName) {
            if (Schema::hasColumn($tableName, 'agency_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropIndex(['agency_id']);
                    $table->dropColumn('agency_id');
                });
            }
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'agency_id')) {
                $table->dropForeign(['agency_id']);
                $table->dropColumn('agency_id');
            }

            if (Schema::hasColumn('users', 'role')) {
                $table->dropColumn('role');
            }
        });
    }
};
