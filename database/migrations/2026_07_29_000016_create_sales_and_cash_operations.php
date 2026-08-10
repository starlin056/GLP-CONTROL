<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->decimal('sale_price_per_gallon', 14, 4)->nullable()->after('timezone');
            $table->decimal('sale_tax_rate', 5, 2)->default(0)->after('sale_price_per_gallon');
        });

        Schema::table('dispensers', function (Blueprint $table) {
            $table->decimal('current_totalizer_gallons', 16, 4)->default(0)->after('mode');
            $table->date('last_calibrated_at')->nullable()->after('current_totalizer_gallons');
            $table->date('calibration_due_at')->nullable()->after('last_calibrated_at');
        });

        Schema::create('cash_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shift_number', 40)->unique();
            $table->dateTime('opened_at');
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->decimal('opening_cash', 14, 2)->default(0);
            $table->decimal('expected_cash', 14, 2)->nullable();
            $table->decimal('counted_cash', 14, 2)->nullable();
            $table->decimal('cash_difference', 14, 2)->nullable();
            $table->string('status', 30)->default('open');
            $table->text('opening_notes')->nullable();
            $table->text('closing_notes')->nullable();
            $table->timestamps();
            $table->index(['station_id', 'status']);
            $table->index(['station_id', 'opened_at']);
        });

        Schema::create('dispenser_shift_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dispenser_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('opening_totalizer', 16, 4);
            $table->decimal('closing_totalizer', 16, 4)->nullable();
            $table->decimal('meter_gallons', 14, 4)->nullable();
            $table->decimal('registered_gallons', 14, 4)->nullable();
            $table->decimal('difference_gallons', 14, 4)->nullable();
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['cash_shift_id', 'dispenser_id']);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->foreignId('tank_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('dispenser_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('sale_number', 40)->unique();
            $table->decimal('gallons', 14, 4);
            $table->decimal('unit_price', 14, 4);
            $table->decimal('subtotal', 14, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('cost_per_gallon', 14, 4)->default(0);
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->string('payment_method', 30);
            $table->decimal('amount_received', 14, 2)->nullable();
            $table->decimal('change_due', 14, 2)->default(0);
            $table->string('customer_name', 180)->default('Consumidor final');
            $table->string('customer_tax_id', 30)->nullable();
            $table->string('status', 20)->default('completed');
            $table->dateTime('sold_at');
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['station_id', 'sold_at']);
            $table->index(['cash_shift_id', 'status']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->string('direction', 10);
            $table->string('payment_method', 30)->default('cash');
            $table->decimal('amount', 14, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->string('description', 255);
            $table->timestamps();
            $table->index(['cash_shift_id', 'payment_method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('dispenser_shift_readings');
        Schema::dropIfExists('cash_shifts');

        Schema::table('dispensers', function (Blueprint $table) {
            $table->dropColumn(['current_totalizer_gallons', 'last_calibrated_at', 'calibration_due_at']);
        });

        Schema::table('stations', function (Blueprint $table) {
            $table->dropColumn(['sale_price_per_gallon', 'sale_tax_rate']);
        });
    }
};
