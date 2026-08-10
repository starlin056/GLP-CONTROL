<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->json('template_snapshot')->nullable()->after('invoice_template_id');
        });

        DB::table('invoices')->whereNotNull('invoice_template_id')->orderBy('id')->eachById(function ($invoice): void {
            $template = DB::table('invoice_templates')->where('id', $invoice->invoice_template_id)->first();
            if (! $template) return;

            DB::table('invoices')->where('id', $invoice->id)->update([
                'template_snapshot' => json_encode([
                    'id' => $template->id,
                    'code' => $template->code,
                    'name' => $template->name,
                    'paper_size' => $template->paper_size ?: 'A4',
                    'show_qr' => (bool) $template->show_qr,
                    'show_tax_breakdown' => (bool) $template->show_tax_breakdown,
                    'footer_text' => $template->footer_text,
                    'primary_color' => $template->primary_color ?: '#111827',
                    'accent_color' => $template->accent_color ?: '#2563eb',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('template_snapshot'));
    }
};
