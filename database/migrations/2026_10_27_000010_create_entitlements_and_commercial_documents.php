<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_modules', function (Blueprint $table) {
            $table->string('kind', 20)->default('commercial')->after('icon');
            $table->boolean('is_required')->default(false)->after('kind');
        });

        Schema::table('commercial_plans', function (Blueprint $table) {
            $table->decimal('annual_price', 12, 2)->nullable()->after('price');
            $table->boolean('modules_configured')->default(false)->after('features');
        });

        Schema::create('system_module_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depends_on_system_module_id')->constrained('system_modules')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['system_module_id', 'depends_on_system_module_id'], 'module_dependency_unique');
        });

        Schema::create('commercial_plan_module', function (Blueprint $table) {
            $table->foreignId('commercial_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('system_module_id')->constrained()->cascadeOnDelete();
            $table->primary(['commercial_plan_id', 'system_module_id'], 'plan_module_primary');
        });

        Schema::create('commercial_plan_permission', function (Blueprint $table) {
            $table->foreignId('commercial_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['commercial_plan_id', 'permission_id'], 'plan_permission_primary');
        });

        Schema::create('company_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('commercial_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('license_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 30)->default('active');
            $table->string('source', 40)->default('migration');
            $table->string('billing_policy', 40)->default('manual_no_charge');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->timestamps();
            $table->unique('company_id');
        });

        Schema::create('license_station', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['license_id', 'station_id']);
        });

        Schema::create('company_module_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('system_module_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 10);
            $table->dateTime('expires_at')->nullable();
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'system_module_id'], 'company_module_override_unique');
        });

        Schema::create('entitlement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 60);
            $table->foreignId('from_plan_id')->nullable()->constrained('commercial_plans')->nullOnDelete();
            $table->foreignId('to_plan_id')->nullable()->constrained('commercial_plans')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('target_company_id')->nullable()->after('company_id')->constrained('companies')->nullOnDelete();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('primary_station_id')->nullable()->constrained('stations')->nullOnDelete();
            $table->foreignId('customer_tax_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->default('business');
            $table->string('legal_name', 180);
            $table->string('trade_name', 180)->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('province', 80)->nullable();
            $table->string('municipality', 80)->nullable();
            $table->string('segment', 60)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('blocked')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'tax_id']);
            $table->index(['company_id', 'legal_name']);
        });

        Schema::create('customer_station', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->constrained()->cascadeOnDelete();
            $table->primary(['customer_id', 'station_id']);
        });

        Schema::create('customer_credit_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('credit_limit', 14, 2)->default(0);
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 40);
            $table->string('name', 180);
            $table->string('item_type', 20)->default('service');
            $table->string('unit', 20)->default('unidad');
            $table->decimal('price', 14, 4)->default(0);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'sku']);
        });

        Schema::create('quote_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('number', 40);
            $table->string('status', 30)->default('draft');
            $table->date('issued_on')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('currency', 3)->default('DOP');
            $table->string('payment_terms', 20)->default('cash');
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->text('notes')->nullable();
            $table->text('conditions')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->foreignId('invoice_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status', 'valid_until']);
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_type', 20)->default('service');
            $table->string('description', 255);
            $table->decimal('quantity', 14, 4);
            $table->string('unit', 20)->default('unidad');
            $table->decimal('unit_price', 14, 4);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        Schema::create('quote_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('station_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->unique()->constrained()->restrictOnDelete();
            $table->string('currency', 3)->default('DOP');
            $table->decimal('original_amount', 14, 2);
            $table->dateTime('issued_at');
            $table->dateTime('due_at');
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->index(['company_id', 'customer_id', 'status']);
            $table->index(['company_id', 'due_at']);
        });

        Schema::create('customer_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('station_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('number', 40);
            $table->decimal('amount', 14, 2);
            $table->decimal('unapplied_amount', 14, 2)->default(0);
            $table->string('currency', 3)->default('DOP');
            $table->string('payment_method', 30);
            $table->string('reference', 120)->nullable();
            $table->string('status', 20)->default('posted');
            $table->dateTime('received_at');
            $table->string('idempotency_key', 120)->unique();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
        });

        Schema::create('receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('receivable_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('idempotency_key', 120)->unique();
            $table->timestamps();
            $table->unique(['customer_receipt_id', 'receivable_id'], 'receipt_receivable_unique');
        });

        Schema::create('receipt_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_receipt_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('receivable_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receivable_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 14, 2);
            $table->string('idempotency_key', 120)->unique();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('item_type', 20)->default('fuel');
            $table->string('description', 255);
            $table->decimal('quantity', 14, 4);
            $table->string('unit', 20)->default('gal');
            $table->decimal('unit_price', 14, 4);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 14, 4)->default(1);
            $table->decimal('unit_price', 14, 4)->default(0);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('cashier_id')->constrained()->nullOnDelete();
            $table->string('idempotency_key', 120)->nullable()->unique()->after('sale_number');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $table->string('payment_condition', 20)->default('cash')->after('currency');
        });

        \Illuminate\Support\Facades\DB::table('sales')->orderBy('id')->select(['id', 'gallons', 'unit_price', 'tax_rate', 'tax', 'total', 'created_at', 'updated_at'])->chunkById(200, function ($sales): void {
            $now = now();
            $rows = [];
            foreach ($sales as $sale) {
                $rows[] = [
                    'sale_id' => $sale->id,
                    'item_type' => 'fuel',
                    'description' => 'GLP',
                    'quantity' => $sale->gallons,
                    'unit' => 'gal',
                    'unit_price' => $sale->unit_price,
                    'discount_amount' => 0,
                    'tax_rate' => $sale->tax_rate,
                    'tax_amount' => $sale->tax,
                    'line_total' => $sale->total,
                    'created_at' => $sale->created_at ?? $now,
                    'updated_at' => $sale->updated_at ?? $now,
                ];
            }
            if ($rows !== []) {
                \Illuminate\Support\Facades\DB::table('sale_items')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('payment_condition');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('idempotency_key');
        });
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('receivable_movements');
        Schema::dropIfExists('receipt_reversals');
        Schema::dropIfExists('receipt_allocations');
        Schema::dropIfExists('customer_receipts');
        Schema::dropIfExists('receivables');
        Schema::dropIfExists('quote_status_histories');
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('quote_sequences');
        Schema::dropIfExists('catalog_items');
        Schema::dropIfExists('customer_credit_terms');
        Schema::dropIfExists('customer_station');
        Schema::dropIfExists('customers');
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_company_id');
        });
        Schema::dropIfExists('entitlement_events');
        Schema::dropIfExists('company_module_overrides');
        Schema::dropIfExists('license_station');
        Schema::dropIfExists('company_subscriptions');
        Schema::dropIfExists('commercial_plan_permission');
        Schema::dropIfExists('commercial_plan_module');
        Schema::dropIfExists('system_module_dependencies');
        Schema::table('commercial_plans', function (Blueprint $table) {
            $table->dropColumn(['annual_price', 'modules_configured']);
        });
        Schema::table('system_modules', function (Blueprint $table) {
            $table->dropColumn(['kind', 'is_required']);
        });
    }
};
