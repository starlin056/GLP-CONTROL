<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tank_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('alert_type', 20);
            $table->date('alert_date');
            $table->decimal('current_gallons', 14, 4);
            $table->decimal('reorder_point_gallons', 14, 4);
            $table->decimal('minimum_reserve_gallons', 14, 4);
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['tank_id', 'user_id', 'alert_type', 'alert_date'], 'inventory_alert_unique');
            $table->index(['tank_id', 'alert_type', 'alert_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_alerts');
    }
};
