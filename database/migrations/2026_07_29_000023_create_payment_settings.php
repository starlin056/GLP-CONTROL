<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('checkout_orders', function (Blueprint $table) {
            $table->unique('public_token');
        });

        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('bank_transfer_enabled')->default(true);
            $table->string('bank_name', 120)->nullable();
            $table->string('account_holder', 180)->nullable();
            $table->string('account_type', 80)->nullable();
            $table->text('account_number')->nullable();
            $table->text('identity')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('cardnet_requested')->default(false);
            $table->string('cardnet_status', 30)->default('not_requested');
            $table->text('cardnet_notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_settings');
        Schema::table('checkout_orders', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
        });
    }
};
