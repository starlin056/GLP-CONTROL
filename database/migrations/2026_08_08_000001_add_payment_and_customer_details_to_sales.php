<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('payment_reference', 100)->nullable()->after('payment_method');
            $table->string('customer_type', 20)->default('consumer')->after('customer_tax_id');
            $table->index(['station_id', 'customer_type']);
        });

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->string('payment_reference', 100)->nullable()->after('payment_method');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('customer_type', 20)->default('consumer')->after('customer_tax_id');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('customer_type');
        });

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dropColumn('payment_reference');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['station_id', 'customer_type']);
            $table->dropColumn(['payment_reference', 'customer_type']);
        });
    }
};
