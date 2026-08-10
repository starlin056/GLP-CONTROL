<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecf_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('environment', 20);
            $table->string('document_type', 10);
            $table->string('encf', 40)->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('request_id', 100)->nullable();
            $table->string('internal_track_id', 100)->nullable();
            $table->string('security_code', 30)->nullable();
            $table->text('qr_url')->nullable();
            $table->text('document_payload')->nullable();
            $table->text('validation_response')->nullable();
            $table->text('response_payload')->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['environment', 'status']);
            $table->index(['internal_track_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecf_documents');
    }
};
