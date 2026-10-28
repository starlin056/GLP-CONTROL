<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (! Schema::hasColumn('companies', 'tax_verified_at')) {
                $table->dateTime('tax_verified_at')->nullable()->after('taxpayer_classification');
            }
            if (! Schema::hasColumn('companies', 'tax_status')) {
                $table->string('tax_status', 40)->nullable()->after('tax_verified_at');
            }
            if (! Schema::hasColumn('companies', 'tax_verification_hash')) {
                $table->char('tax_verification_hash', 64)->nullable()->after('tax_status');
            }
            if (! Schema::hasColumn('companies', 'economic_activity')) {
                $table->string('economic_activity', 255)->nullable()->after('tax_verification_hash');
            }
            if (! Schema::hasColumn('companies', 'payment_regime')) {
                $table->string('payment_regime', 80)->nullable()->after('economic_activity');
            }
            if (! Schema::hasColumn('companies', 'ecf_certificate_uploaded_at')) {
                $table->dateTime('ecf_certificate_uploaded_at')->nullable()->after('contingency_notes');
            }
            if (! Schema::hasColumn('companies', 'ecf_certificate_expires_at')) {
                $table->dateTime('ecf_certificate_expires_at')->nullable()->after('ecf_certificate_uploaded_at');
            }
            if (! Schema::hasColumn('companies', 'ecf_certificate_subject')) {
                $table->string('ecf_certificate_subject', 255)->nullable()->after('ecf_certificate_expires_at');
            }
            if (! Schema::hasColumn('companies', 'ecf_certificate_fingerprint')) {
                $table->string('ecf_certificate_fingerprint', 64)->nullable()->after('ecf_certificate_subject');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'tax_verified_at',
                'tax_status',
                'tax_verification_hash',
                'economic_activity',
                'payment_regime',
                'ecf_certificate_uploaded_at',
                'ecf_certificate_expires_at',
                'ecf_certificate_subject',
                'ecf_certificate_fingerprint',
            ]);
        });
    }
};

