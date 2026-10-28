<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('payment_settings')) {
            Schema::table('payment_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('payment_settings', 'phone')) {
                    $table->string('phone', 40)->nullable()->after('identity');
                }
                if (! Schema::hasColumn('payment_settings', 'email')) {
                    $table->string('email', 120)->nullable()->after('phone');
                }
            });

            if (! DB::table('payment_settings')->exists()) {
                DB::table('payment_settings')->insert([
                    'bank_transfer_enabled' => true,
                    'instructions' => 'Configure la cuenta destino desde Administración Master antes de recibir transferencias.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('checkout_orders')) {
            Schema::table('checkout_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('checkout_orders', 'order_type')) {
                    $table->string('order_type', 40)->default('new_subscription')->after('payment_method');
                }
                if (! Schema::hasColumn('checkout_orders', 'renewal_period')) {
                    $table->string('renewal_period', 30)->nullable()->after('order_type');
                }
                if (! Schema::hasColumn('checkout_orders', 'discount_amount')) {
                    $table->decimal('discount_amount', 12, 2)->default(0)->after('tax');
                }
                if (! Schema::hasColumn('checkout_orders', 'discount_percent')) {
                    $table->decimal('discount_percent', 5, 2)->default(0)->after('discount_amount');
                }
                if (! Schema::hasColumn('checkout_orders', 'days_to_add')) {
                    $table->unsignedInteger('days_to_add')->nullable()->after('discount_percent');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('checkout_orders')) {
            Schema::table('checkout_orders', function (Blueprint $table) {
                $table->dropColumn(['order_type', 'renewal_period', 'discount_amount', 'discount_percent', 'days_to_add']);
            });
        }

        if (Schema::hasTable('payment_settings')) {
            Schema::table('payment_settings', function (Blueprint $table) {
                $table->dropColumn(['phone', 'email']);
            });
        }
    }
};
