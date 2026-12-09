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
        Schema::disableForeignKeyConstraints();

        try {
            foreach (self::DOMAIN_TABLES as $tableName) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('agency_id')->nullable(false)->change();
                });

                if (! $this->hasForeignKey($tableName, 'agency_id')) {
                    Schema::table($tableName, function (Blueprint $table) {
                        $table->foreign('agency_id')->references('id')->on('agencies')->cascadeOnDelete();
                    });
                }
            }

            foreach (['owners', 'tenants'] as $tableName) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if ($this->hasIndex($tableName, "{$tableName}_dni_unique")) {
                        $table->dropUnique(['dni']);
                    }
                    if ($this->hasIndex($tableName, "{$tableName}_email_unique")) {
                        $table->dropUnique(['email']);
                    }
                    if (! $this->hasIndex($tableName, "{$tableName}_agency_id_dni_unique")) {
                        $table->unique(['agency_id', 'dni']);
                    }
                    if (! $this->hasIndex($tableName, "{$tableName}_agency_id_email_unique")) {
                        $table->unique(['agency_id', 'email']);
                    }
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            foreach (['owners', 'tenants'] as $tableName) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if ($this->hasIndex($tableName, "{$tableName}_agency_id_dni_unique")) {
                        $table->dropUnique(['agency_id', 'dni']);
                    }
                    if ($this->hasIndex($tableName, "{$tableName}_agency_id_email_unique")) {
                        $table->dropUnique(['agency_id', 'email']);
                    }
                    if (! $this->hasIndex($tableName, "{$tableName}_dni_unique")) {
                        $table->unique('dni');
                    }
                    if (! $this->hasIndex($tableName, "{$tableName}_email_unique")) {
                        $table->unique('email');
                    }
                });
            }

            foreach (self::DOMAIN_TABLES as $tableName) {
                if ($this->hasForeignKey($tableName, 'agency_id')) {
                    Schema::table($tableName, function (Blueprint $table) {
                        $table->dropForeign(['agency_id']);
                    });
                }

                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('agency_id')->nullable()->change();
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function hasIndex(string $tableName, string $indexName): bool
    {
        foreach (Schema::getIndexes($tableName) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKey(string $tableName, string $column): bool
    {
        foreach (Schema::getForeignKeys($tableName) as $fk) {
            if (in_array($column, $fk['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
};
