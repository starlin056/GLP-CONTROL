<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('reference_invoice_id')->nullable()->after('fiscal_authorization_id')->constrained('invoices')->nullOnDelete();
            $table->string('modification_code', 10)->nullable()->after('reference_invoice_id');
            $table->string('modification_reason', 255)->nullable()->after('modification_code');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reference_invoice_id');
            $table->dropColumn(['modification_code', 'modification_reason']);
        });
    }
};

