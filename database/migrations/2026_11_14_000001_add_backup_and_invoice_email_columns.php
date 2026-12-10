<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'backup_email')) {
                $table->string('backup_email', 255)->nullable()->after('email');
            }
            if (! Schema::hasColumn('companies', 'auto_email_invoices')) {
                $table->boolean('auto_email_invoices')->default(true)->after('backup_email');
            }
            if (! Schema::hasColumn('companies', 'auto_email_attach_xml')) {
                $table->boolean('auto_email_attach_xml')->default(false)->after('auto_email_invoices');
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'customer_email')) {
                $table->string('customer_email', 255)->nullable()->after('customer_address');
            }
            if (! Schema::hasColumn('invoices', 'emailed_at')) {
                $table->timestamp('emailed_at')->nullable()->after('void_reason');
            }
            if (! Schema::hasColumn('invoices', 'emailed_to')) {
                $table->string('emailed_to', 255)->nullable()->after('emailed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            foreach (['emailed_to', 'emailed_at', 'customer_email'] as $col) {
                if (Schema::hasColumn('invoices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('companies', function (Blueprint $table): void {
            foreach (['auto_email_attach_xml', 'auto_email_invoices', 'backup_email'] as $col) {
                if (Schema::hasColumn('companies', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
