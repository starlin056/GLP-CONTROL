<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('external_tenant_id', 200)->nullable()->unique()->after('id');
            $table->string('zarelafact_fiscal_account_id', 100)->nullable()->after('external_tenant_id');
            $table->string('zarelafact_production_state', 30)->default('inactive')->after('zarelafact_fiscal_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'external_tenant_id',
                'zarelafact_fiscal_account_id',
                'zarelafact_production_state',
            ]);
        });
    }
};

