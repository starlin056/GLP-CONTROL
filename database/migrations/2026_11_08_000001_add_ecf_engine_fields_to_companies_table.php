<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'ecf_engine_mode')) {
                $table->string('ecf_engine_mode', 30)->default('sellernet')->after('mseller_environment');
            }
            if (! Schema::hasColumn('companies', 'ecf_custom_base_url')) {
                $table->string('ecf_custom_base_url', 255)->nullable()->after('ecf_engine_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $cols = array_filter(['ecf_engine_mode', 'ecf_custom_base_url'], fn (string $c) => Schema::hasColumn('companies', $c));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
