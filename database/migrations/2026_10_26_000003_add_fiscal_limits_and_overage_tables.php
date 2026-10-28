<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_plans', function (Blueprint $table) {
            $table->unsignedInteger('max_fiscal_invoices')->default(50)->after('max_stations');
            $table->decimal('extra_fiscal_invoice_price', 10, 2)->default(1.00)->after('max_fiscal_invoices');
            $table->boolean('allow_overage')->default(true)->after('extra_fiscal_invoice_price');
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->unsignedInteger('max_fiscal_invoices')->nullable()->default(50)->after('max_stations');
            $table->decimal('extra_fiscal_invoice_price', 10, 2)->default(1.00)->after('max_fiscal_invoices');
            $table->boolean('allow_overage')->default(true)->after('extra_fiscal_invoice_price');
            $table->dateTime('fiscal_cycle_starts_at')->nullable()->after('allow_overage');
        });

        Schema::table('checkout_orders', function (Blueprint $table) {
            $table->unsignedInteger('fiscal_invoices_included')->default(0)->after('total');
            $table->unsignedInteger('fiscal_invoices_used')->default(0)->after('fiscal_invoices_included');
            $table->unsignedInteger('fiscal_invoices_extra')->default(0)->after('fiscal_invoices_used');
            $table->decimal('fiscal_extra_amount', 12, 2)->default(0.00)->after('fiscal_invoices_extra');
        });
    }

    public function down(): void
    {
        Schema::table('checkout_orders', function (Blueprint $table) {
            $table->dropColumn([
                'fiscal_invoices_included',
                'fiscal_invoices_used',
                'fiscal_invoices_extra',
                'fiscal_extra_amount',
            ]);
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->dropColumn([
                'max_fiscal_invoices',
                'extra_fiscal_invoice_price',
                'allow_overage',
                'fiscal_cycle_starts_at',
            ]);
        });

        Schema::table('commercial_plans', function (Blueprint $table) {
            $table->dropColumn([
                'max_fiscal_invoices',
                'extra_fiscal_invoice_price',
                'allow_overage',
            ]);
        });
    }
};

