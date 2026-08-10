<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tank_readings', function (Blueprint $table) {
            $table->decimal('theoretical_gallons_at_reading', 14, 4)->nullable()->after('volume_gallons');
            $table->decimal('difference_gallons', 14, 4)->nullable()->after('theoretical_gallons_at_reading');
        });
    }

    public function down(): void
    {
        Schema::table('tank_readings', fn (Blueprint $table) => $table->dropColumn(['theoretical_gallons_at_reading', 'difference_gallons']));
    }
};
