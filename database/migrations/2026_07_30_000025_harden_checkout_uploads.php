<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('checkout_orders', 'request_ip_hash')) {
            Schema::table('checkout_orders', function (Blueprint $table): void {
                $table->char('request_ip_hash', 64)->nullable()->after('public_token')->index();
            });
        }

        Schema::table('bank_transfer_submissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('receipt_size_bytes')->default(0)->after('receipt_sha256');
            $table->string('receipt_mime_type', 100)->nullable()->after('receipt_size_bytes');
            $table->string('scan_status', 30)->default('pending')->after('receipt_mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('bank_transfer_submissions', function (Blueprint $table): void {
            $table->dropColumn(['receipt_size_bytes', 'receipt_mime_type', 'scan_status']);
        });
        if (Schema::hasColumn('checkout_orders', 'request_ip_hash')) {
            Schema::table('checkout_orders', function (Blueprint $table): void {
                $table->dropIndex(['request_ip_hash']);
                $table->dropColumn('request_ip_hash');
            });
        }
    }
};
