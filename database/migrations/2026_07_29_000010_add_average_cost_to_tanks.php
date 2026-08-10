<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::table('tanks', fn (Blueprint $table) => $table->decimal('average_cost_per_gallon', 14, 4)->default(0)->after('minimum_reserve_gallons')); } public function down(): void { Schema::table('tanks', fn (Blueprint $table) => $table->dropColumn('average_cost_per_gallon')); } };
