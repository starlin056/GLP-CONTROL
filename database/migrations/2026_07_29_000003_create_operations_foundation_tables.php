<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name');
            $table->string('trade_name')->nullable();
            $table->string('tax_id', 30)->nullable()->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('timezone')->default('America/Santo_Domingo');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->foreignId('station_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $table->string('role', 40)->default('cashier')->after('password');
            $table->boolean('active')->default(true)->after('role');
        });

        Schema::create('tanks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('serial_number', 100)->nullable();
            $table->string('manufacturer')->nullable();
            $table->string('model')->nullable();
            $table->decimal('nominal_capacity_gallons', 14, 4);
            $table->decimal('operational_capacity_gallons', 14, 4);
            $table->decimal('minimum_reserve_gallons', 14, 4)->default(0);
            $table->string('meter_type', 50)->default('manual');
            $table->string('status', 30)->default('active');
            $table->timestamps();
            $table->unique(['station_id', 'code']);
        });

        Schema::create('dispensers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained()->restrictOnDelete();
            $table->foreignId('tank_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->unsignedSmallInteger('hose_count')->default(1);
            $table->string('unit', 20)->default('gallon');
            $table->string('mode', 30)->default('manual');
            $table->string('status', 30)->default('available');
            $table->timestamps();
            $table->unique(['station_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispensers');
        Schema::dropIfExists('tanks');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('station_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn(['role', 'active']);
        });
        Schema::dropIfExists('stations');
        Schema::dropIfExists('companies');
    }
};
