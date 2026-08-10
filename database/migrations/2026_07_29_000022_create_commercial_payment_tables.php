<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('commercial_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 120);
            $table->decimal('price', 12, 2);
            $table->string('currency', 3)->default('DOP');
            $table->unsignedSmallInteger('billing_period_days')->default(30);
            $table->text('description')->nullable();
            $table->unsignedInteger('max_users');
            $table->unsignedInteger('max_stations')->default(1);
            $table->json('features')->nullable();
            $table->boolean('featured')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checkout_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_token', 64);
            $table->foreignId('commercial_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_email');
            $table->string('customer_phone', 40)->nullable();
            $table->string('company_legal_name', 180);
            $table->string('company_trade_name', 180)->nullable();
            $table->string('company_tax_id', 30)->nullable();
            $table->string('station_name', 180);
            $table->string('station_code', 30)->default('EST-01');
            $table->string('payment_method', 30);
            $table->string('status', 40)->default('pending_payment');
            $table->string('currency', 3)->default('DOP');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->json('plan_snapshot');
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'payment_method', 'created_at']);
            $table->index(['customer_email', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_order_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_transaction_id', 150)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->string('status', 40)->default('pending');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('DOP');
            $table->string('authorization_code', 100)->nullable();
            $table->string('card_brand', 40)->nullable();
            $table->string('card_last_four', 4)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_transaction_id']);
            $table->index(['provider', 'status', 'created_at']);
        });

        Schema::create('bank_transfer_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('bank_name', 120);
            $table->string('account_holder', 180);
            $table->string('reference', 100);
            $table->dateTime('transferred_at');
            $table->decimal('amount', 12, 2);
            $table->string('receipt_path');
            $table->char('receipt_sha256', 64);
            $table->string('status', 30)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->unique(['bank_name', 'reference']);
            $table->unique('receipt_sha256');
            $table->index(['status', 'created_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 30);
            $table->string('provider_event_id', 160)->unique();
            $table->string('event_type', 80);
            $table->string('status', 30)->default('received');
            $table->char('payload_hash', 64);
            $table->longText('payload')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['provider', 'status', 'created_at']);
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->foreignId('commercial_plan_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $table->foreignId('checkout_order_id')->nullable()->after('commercial_plan_id')->unique()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->after('checkout_order_id')->unique()->constrained()->nullOnDelete();
            $table->unsignedInteger('max_stations')->default(1)->after('max_users');
        });

        $plans = collect(config('commercial.plans'))->values()->map(function (array $plan, int $index): array {
            return [
                'code' => str($plan['name'])->slug()->toString(),
                'name' => $plan['name'],
                'price' => $plan['price'],
                'currency' => 'DOP',
                'billing_period_days' => 30,
                'description' => $plan['description'],
                'max_users' => $plan['users'],
                'max_stations' => (int) filter_var($plan['stations'], FILTER_SANITIZE_NUMBER_INT) ?: 1,
                'features' => json_encode($plan['features'], JSON_UNESCAPED_UNICODE),
                'featured' => $plan['featured'],
                'active' => true,
                'sort_order' => ($index + 1) * 10,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        })->all();

        DB::table('commercial_plans')->insert($plans);
    }

    public function down(): void
    {
        Schema::table('licenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_id');
            $table->dropConstrainedForeignId('checkout_order_id');
            $table->dropConstrainedForeignId('commercial_plan_id');
            $table->dropColumn('max_stations');
        });
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('bank_transfer_submissions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('checkout_orders');
        Schema::dropIfExists('commercial_plans');
    }
};
