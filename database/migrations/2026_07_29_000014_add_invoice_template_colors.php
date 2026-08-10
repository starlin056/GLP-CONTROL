<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::table('invoice_templates', function (Blueprint $table) { $table->string('primary_color', 20)->default('#111827')->after('footer_text'); $table->string('accent_color', 20)->default('#2563eb')->after('primary_color'); }); } public function down(): void { Schema::table('invoice_templates', fn (Blueprint $table) => $table->dropColumn(['primary_color','accent_color'])); } };
