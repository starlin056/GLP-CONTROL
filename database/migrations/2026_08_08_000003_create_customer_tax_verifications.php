<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_tax_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_tax_profile_id')->nullable()->constrained('customer_tax_profiles')->nullOnDelete();
            $table->string('tax_id', 20);
            $table->string('source', 60);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('result_status', 40);
            $table->string('verification_hash', 64)->nullable();
            $table->text('response_payload')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'tax_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_tax_verifications');
    }
};
