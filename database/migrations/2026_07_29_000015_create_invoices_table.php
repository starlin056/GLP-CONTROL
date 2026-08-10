<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('invoice_template_id')->nullable()->constrained('invoice_templates')->nullOnDelete();
            $table->foreignId('fiscal_authorization_id')->nullable()->constrained('fiscal_authorizations')->nullOnDelete();
            $table->string('public_token', 64)->unique();
            $table->string('verification_signature', 64);
            $table->string('document_type', 10);
            $table->string('ncf', 40);
            $table->unsignedBigInteger('sequence')->nullable();
            $table->dateTime('issued_at');
            $table->string('customer_name', 180);
            $table->string('customer_tax_id', 30)->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('currency', 3)->default('DOP');
            $table->string('status', 20)->default('issued');
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'ncf']);
            $table->index(['company_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
