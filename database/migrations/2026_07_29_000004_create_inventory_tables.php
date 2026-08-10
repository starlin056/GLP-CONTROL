<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tank_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tank_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('measured_at');
            $table->dateTime('received_at');
            $table->decimal('level_percent', 7, 4);
            $table->decimal('volume_gallons', 14, 4);
            $table->decimal('temperature', 8, 3)->nullable();
            $table->string('source', 30)->default('manual');
            $table->string('quality', 30)->default('valid');
            $table->text('observation');
            $table->string('external_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['tank_id', 'measured_at']);
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->foreignId('tank_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->decimal('quantity_gallons', 14, 4);
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->text('observation')->nullable();
            $table->timestamps();
            $table->index(['tank_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('tank_readings');
    }
};
