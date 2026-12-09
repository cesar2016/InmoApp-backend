<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('agencies', 'subscription_expires_at')) {
            Schema::table('agencies', function (Blueprint $table) {
                $table->timestamp('subscription_expires_at')->nullable()->after('suspended_at');
            });
        }

        if (! Schema::hasTable('agency_payments')) {
            Schema::create('agency_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_id')->constrained('agencies')->cascadeOnDelete();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('days')->default(30);
                $table->decimal('amount', 15, 2);
                $table->timestamp('paid_at');
                $table->timestamp('starts_at');
                $table->timestamp('expires_at');
                $table->string('notes')->nullable();
                $table->timestamps();

                $table->index(['agency_id', 'paid_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_payments');

        if (Schema::hasColumn('agencies', 'subscription_expires_at')) {
            Schema::table('agencies', function (Blueprint $table) {
                $table->dropColumn('subscription_expires_at');
            });
        }
    }
};
