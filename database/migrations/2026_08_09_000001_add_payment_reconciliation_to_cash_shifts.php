<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->json('expected_payment_totals')->nullable()->after('cash_difference');
            $table->json('counted_payment_totals')->nullable()->after('expected_payment_totals');
            $table->json('payment_differences')->nullable()->after('counted_payment_totals');
            $table->decimal('expected_reconciliation_total', 14, 2)->nullable()->after('payment_differences');
            $table->decimal('counted_reconciliation_total', 14, 2)->nullable()->after('expected_reconciliation_total');
            $table->decimal('reconciliation_difference', 14, 2)->nullable()->after('counted_reconciliation_total');
        });
    }

    public function down(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->dropColumn([
                'expected_payment_totals',
                'counted_payment_totals',
                'payment_differences',
                'expected_reconciliation_total',
                'counted_reconciliation_total',
                'reconciliation_difference',
            ]);
        });
    }
};
