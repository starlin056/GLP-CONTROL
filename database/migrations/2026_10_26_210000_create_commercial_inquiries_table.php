<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('contact_name', 120);
            $table->string('company_name', 160);
            $table->string('phone', 40);
            $table->string('email', 160);
            $table->text('message')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_inquiries');
    }
};
