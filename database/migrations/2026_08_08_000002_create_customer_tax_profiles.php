<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_tax_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('tax_id', 20);
            $table->string('identification_type', 20);
            $table->string('legal_name', 180);
            $table->string('trade_name', 180)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('economic_activity', 255)->nullable();
            $table->date('started_at')->nullable();
            $table->string('tax_status', 40)->nullable();
            $table->string('payment_regime', 80)->nullable();
            $table->string('source', 60)->default('rnc_lookup_api');
            $table->string('verification_hash', 64)->nullable();
            $table->dateTime('last_verified_at')->nullable();
            $table->text('source_payload')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'tax_id']);
            $table->index(['company_id', 'last_verified_at']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_tax_profile_id')->nullable()->after('customer_type')->constrained('customer_tax_profiles')->nullOnDelete();
            $table->string('customer_address', 255)->nullable()->after('customer_tax_profile_id');
            $table->string('customer_trade_name', 180)->nullable()->after('customer_address');
            $table->string('customer_tax_status', 40)->nullable()->after('customer_trade_name');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('customer_tax_profile_id')->nullable()->after('customer_type')->constrained('customer_tax_profiles')->nullOnDelete();
            $table->string('customer_address', 255)->nullable()->after('customer_tax_profile_id');
            $table->string('customer_trade_name', 180)->nullable()->after('customer_address');
            $table->string('customer_tax_status', 40)->nullable()->after('customer_trade_name');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['customer_tax_profile_id']);
            $table->dropColumn(['customer_tax_profile_id', 'customer_address', 'customer_trade_name', 'customer_tax_status']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['customer_tax_profile_id']);
            $table->dropColumn(['customer_tax_profile_id', 'customer_address', 'customer_trade_name', 'customer_tax_status']);
        });

        Schema::dropIfExists('customer_tax_profiles');
    }
};
