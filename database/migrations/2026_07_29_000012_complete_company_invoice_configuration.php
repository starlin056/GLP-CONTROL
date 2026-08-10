<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::table('companies', function (Blueprint $table) { $table->foreignId('selected_invoice_template_id')->nullable()->after('logo_path')->constrained('invoice_templates')->nullOnDelete(); }); Schema::table('invoice_templates', function (Blueprint $table) { $table->boolean('show_qr')->default(true)->after('active'); $table->boolean('show_tax_breakdown')->default(true)->after('show_qr'); $table->string('footer_text', 255)->nullable()->after('show_tax_breakdown'); }); } public function down(): void { Schema::table('companies', function (Blueprint $table) { $table->dropConstrainedForeignId('selected_invoice_template_id'); }); Schema::table('invoice_templates', function (Blueprint $table) { $table->dropColumn(['show_qr','show_tax_breakdown','footer_text']); }); } };
