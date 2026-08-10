<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_purchases', function (Blueprint $table) {
            $table->string('status', 30)->default('draft')->after('observation');
            $table->string('document_type', 30)->default('invoice')->after('supplier_id');
            $table->string('invoice_number', 100)->nullable()->after('document_type');
            $table->date('invoice_date')->nullable()->after('invoice_number');
            $table->decimal('gallons_ordered', 14, 4)->nullable()->after('gallons_received');
            $table->decimal('gallons_invoiced', 14, 4)->nullable()->after('gallons_ordered');
            $table->decimal('transport_cost', 14, 2)->default(0)->after('unit_cost');
            $table->decimal('other_costs', 14, 2)->default(0)->after('transport_cost');
            $table->decimal('subtotal', 14, 2)->nullable()->after('other_costs');
            $table->decimal('total_cost', 14, 2)->nullable()->after('subtotal');
            $table->string('vehicle_plate', 30)->nullable()->after('total_cost');
            $table->string('trip_number', 80)->nullable()->after('vehicle_plate');
            $table->string('driver_name')->nullable()->after('trip_number');
            $table->string('carrier_name')->nullable()->after('driver_name');
            $table->string('truck_seal', 80)->nullable()->after('carrier_name');
            $table->decimal('tank_before_gallons', 14, 4)->nullable()->after('truck_seal');
            $table->decimal('tank_after_gallons', 14, 4)->nullable()->after('tank_before_gallons');
            $table->decimal('received_difference_gallons', 14, 4)->nullable()->after('tank_after_gallons');
            $table->foreignId('approved_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable()->after('approved_by');
            $table->foreignId('rejected_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->dateTime('rejected_at')->nullable()->after('rejected_by');
            $table->text('rejection_reason')->nullable()->after('rejected_at');
            $table->index(['station_id', 'status', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_purchases', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['rejected_by']);
            $table->dropColumn(['status', 'document_type', 'invoice_number', 'invoice_date', 'gallons_ordered', 'gallons_invoiced', 'transport_cost', 'other_costs', 'subtotal', 'total_cost', 'vehicle_plate', 'trip_number', 'driver_name', 'carrier_name', 'truck_seal', 'tank_before_gallons', 'tank_after_gallons', 'received_difference_gallons', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason']);
        });
    }
};
