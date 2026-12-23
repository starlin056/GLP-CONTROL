<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'monthly_auto_send_enabled')) {
                $table->boolean('monthly_auto_send_enabled')->default(true)->after('auto_email_attach_xml');
            }
            if (! Schema::hasColumn('companies', 'monthly_auto_send_package')) {
                $table->string('monthly_auto_send_package', 30)->default('zip_excel')->after('monthly_auto_send_enabled');
            }
            if (! Schema::hasColumn('companies', 'monthly_auto_send_window_start')) {
                $table->string('monthly_auto_send_window_start', 5)->default('01:00')->after('monthly_auto_send_package');
            }
            if (! Schema::hasColumn('companies', 'monthly_auto_send_window_end')) {
                $table->string('monthly_auto_send_window_end', 5)->default('05:00')->after('monthly_auto_send_window_start');
            }
            if (! Schema::hasColumn('companies', 'monthly_auto_send_note')) {
                $table->string('monthly_auto_send_note', 400)->nullable()->after('monthly_auto_send_window_end');
            }
        });

        if (! Schema::hasTable('company_monthly_invoice_recipients')) {
            Schema::create('company_monthly_invoice_recipients', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('email', 255);
                $table->string('label', 100)->nullable();
                $table->boolean('active')->default(true);
                $table->string('source', 30)->default('manual_send');
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('last_sent_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'email'], 'cmir_company_email_unique');
                $table->index(['company_id', 'active'], 'cmir_company_active_idx');
            });
        }

        if (! Schema::hasTable('monthly_invoice_dispatch_logs')) {
            Schema::create('monthly_invoice_dispatch_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('period_month', 7);
                $table->string('status', 30)->default('processing');
                $table->string('package', 30)->default('zip_excel');
                $table->string('delivery_mode', 30)->nullable();
                $table->unsignedInteger('total_invoices')->default(0);
                $table->unsignedInteger('valid_invoices')->default(0);
                $table->unsignedInteger('voided_invoices')->default(0);
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->json('recipients_json')->nullable();
                $table->json('delivered_recipients_json')->nullable();
                $table->json('failed_recipients_json')->nullable();
                $table->json('files_json')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->text('error_message')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'period_month'], 'midl_company_period_unique');
                $table->index(['period_month', 'status'], 'midl_period_status_idx');
            });
        }

        // Migrar backup_email existente en companies hacia la nueva tabla de destinatarios sin duplicar
        if (Schema::hasColumn('companies', 'backup_email') && Schema::hasTable('company_monthly_invoice_recipients')) {
            $now = now();
            $companies = DB::table('companies')
                ->select(['id', 'backup_email'])
                ->whereNotNull('backup_email')
                ->get();

            foreach ($companies as $company) {
                $email = mb_strtolower(trim((string) $company->backup_email), 'UTF-8');
                if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }

                DB::table('company_monthly_invoice_recipients')->insertOrIgnore([
                    'company_id' => $company->id,
                    'email' => $email,
                    'label' => 'Correo de respaldo principal',
                    'active' => true,
                    'source' => 'backup_migration',
                    'added_by' => null,
                    'last_sent_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_invoice_dispatch_logs');
        Schema::dropIfExists('company_monthly_invoice_recipients');

        Schema::table('companies', function (Blueprint $table): void {
            foreach ([
                'monthly_auto_send_note',
                'monthly_auto_send_window_end',
                'monthly_auto_send_window_start',
                'monthly_auto_send_package',
                'monthly_auto_send_enabled',
            ] as $col) {
                if (Schema::hasColumn('companies', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
