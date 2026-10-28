<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (! Schema::hasColumn('companies', 'mseller_email')) {
                $table->text('mseller_email')->nullable()->after('zarelafact_production_state');
            }
            if (! Schema::hasColumn('companies', 'mseller_password')) {
                $table->text('mseller_password')->nullable()->after('mseller_email');
            }
            if (! Schema::hasColumn('companies', 'mseller_api_key_testecf')) {
                $table->text('mseller_api_key_testecf')->nullable()->after('mseller_password');
            }
            if (! Schema::hasColumn('companies', 'mseller_api_key_certecf')) {
                $table->text('mseller_api_key_certecf')->nullable()->after('mseller_api_key_testecf');
            }
            if (! Schema::hasColumn('companies', 'mseller_api_key_ecf')) {
                $table->text('mseller_api_key_ecf')->nullable()->after('mseller_api_key_certecf');
            }
            if (! Schema::hasColumn('companies', 'mseller_webhook_secret')) {
                $table->text('mseller_webhook_secret')->nullable()->after('mseller_api_key_ecf');
            }
            if (! Schema::hasColumn('companies', 'mseller_environment')) {
                $table->string('mseller_environment', 20)->default('TesteCF')->after('mseller_webhook_secret');
            }
            if (! Schema::hasColumn('companies', 'mseller_enabled')) {
                $table->boolean('mseller_enabled')->default(true)->after('mseller_environment');
            }
            if (! Schema::hasColumn('companies', 'mseller_monthly_req_limit')) {
                $table->unsignedInteger('mseller_monthly_req_limit')->default(1000)->after('mseller_enabled');
            }
            if (! Schema::hasColumn('companies', 'mseller_requests_used_month')) {
                $table->unsignedInteger('mseller_requests_used_month')->default(0)->after('mseller_monthly_req_limit');
            }
            if (! Schema::hasColumn('companies', 'mseller_requests_month_key')) {
                $table->string('mseller_requests_month_key', 7)->nullable()->after('mseller_requests_used_month');
            }
            if (! Schema::hasColumn('companies', 'taxpayer_classification')) {
                $table->string('taxpayer_classification', 30)->nullable()->after('mseller_requests_month_key');
            }
            if (! Schema::hasColumn('companies', 'ecf_certification_status')) {
                $table->string('ecf_certification_status', 30)->default('pending')->after('taxpayer_classification');
            }
            if (! Schema::hasColumn('companies', 'electronic_issuer_since')) {
                $table->date('electronic_issuer_since')->nullable()->after('ecf_certification_status');
            }
            if (! Schema::hasColumn('companies', 'contingency_mode')) {
                $table->string('contingency_mode', 30)->default('none')->after('electronic_issuer_since');
            }
            if (! Schema::hasColumn('companies', 'contingency_started_at')) {
                $table->dateTime('contingency_started_at')->nullable()->after('contingency_mode');
            }
            if (! Schema::hasColumn('companies', 'contingency_notes')) {
                $table->string('contingency_notes', 500)->nullable()->after('contingency_started_at');
            }
            if (! Schema::hasColumn('companies', 'municipio_code')) {
                $table->string('municipio_code', 10)->nullable()->after('address');
            }
            if (! Schema::hasColumn('companies', 'provincia_code')) {
                $table->string('provincia_code', 10)->nullable()->after('municipio_code');
            }
        });

        Schema::table('commercial_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('commercial_plans', 'hard_max_fiscal_invoices')) {
                $table->unsignedInteger('hard_max_fiscal_invoices')->nullable()->after('allow_overage');
            }
        });

        Schema::table('licenses', function (Blueprint $table) {
            if (! Schema::hasColumn('licenses', 'hard_max_fiscal_invoices')) {
                $table->unsignedInteger('hard_max_fiscal_invoices')->nullable()->after('allow_overage');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'indicador_nota_credito')) {
                $table->unsignedTinyInteger('indicador_nota_credito')->nullable()->after('modification_reason');
            }
            if (! Schema::hasColumn('invoices', 'foreign_currency')) {
                $table->string('foreign_currency', 3)->nullable()->after('currency');
            }
            if (! Schema::hasColumn('invoices', 'exchange_rate')) {
                $table->decimal('exchange_rate', 12, 4)->nullable()->after('foreign_currency');
            }
            if (! Schema::hasColumn('invoices', 'withholding_itbis')) {
                $table->decimal('withholding_itbis', 14, 2)->default(0)->after('tax');
            }
            if (! Schema::hasColumn('invoices', 'withholding_isr')) {
                $table->decimal('withholding_isr', 14, 2)->default(0)->after('withholding_itbis');
            }
            if (! Schema::hasColumn('invoices', 'additional_ecf_data')) {
                $table->json('additional_ecf_data')->nullable()->after('payment_condition');
            }
            if (! Schema::hasColumn('invoices', 'is_contingency')) {
                $table->boolean('is_contingency')->default(false)->after('additional_ecf_data');
            }
            if (! Schema::hasColumn('invoices', 'contingency_type')) {
                $table->string('contingency_type', 30)->nullable()->after('is_contingency');
            }
            if (! Schema::hasColumn('invoices', 'replaced_ncf')) {
                $table->string('replaced_ncf', 25)->nullable()->after('contingency_type');
            }
        });

        if (Schema::hasTable('invoice_items')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                if (! Schema::hasColumn('invoice_items', 'unit_code')) {
                    $table->string('unit_code', 10)->default('43')->after('quantity');
                }
                if (! Schema::hasColumn('invoice_items', 'good_or_service')) {
                    $table->unsignedTinyInteger('good_or_service')->default(1)->after('unit_code');
                }
                if (! Schema::hasColumn('invoice_items', 'billing_indicator')) {
                    $table->unsignedTinyInteger('billing_indicator')->nullable()->after('good_or_service');
                }
                if (! Schema::hasColumn('invoice_items', 'withholding_itbis')) {
                    $table->decimal('withholding_itbis', 14, 2)->default(0)->after('tax_rate');
                }
                if (! Schema::hasColumn('invoice_items', 'withholding_isr')) {
                    $table->decimal('withholding_isr', 14, 2)->default(0)->after('withholding_itbis');
                }
            });
        }

        Schema::table('ecf_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('ecf_documents', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('ecf_documents', 'cash_shift_id')) {
                $table->foreignId('cash_shift_id')->nullable()->after('sale_id')->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('ecf_documents', 'issued_by')) {
                $table->foreignId('issued_by')->nullable()->after('cash_shift_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('ecf_documents', 'mseller_status')) {
                $table->string('mseller_status', 50)->nullable()->after('status');
            }
            if (! Schema::hasColumn('ecf_documents', 'dgii_track_id')) {
                $table->string('dgii_track_id', 100)->nullable()->after('internal_track_id');
            }
            if (! Schema::hasColumn('ecf_documents', 'signed_date')) {
                $table->string('signed_date', 40)->nullable()->after('qr_url');
            }
            if (! Schema::hasColumn('ecf_documents', 'signed_xml')) {
                $table->longText('signed_xml')->nullable()->after('response_payload');
            }
            if (! Schema::hasColumn('ecf_documents', 'dgii_messages')) {
                $table->json('dgii_messages')->nullable()->after('signed_xml');
            }
            if (! Schema::hasColumn('ecf_documents', 'commercial_approval_status')) {
                $table->string('commercial_approval_status', 30)->nullable()->after('dgii_messages');
            }
            if (! Schema::hasColumn('ecf_documents', 'is_contingency')) {
                $table->boolean('is_contingency')->default(false)->after('commercial_approval_status');
            }
            if (! Schema::hasColumn('ecf_documents', 'contingency_deadline_at')) {
                $table->dateTime('contingency_deadline_at')->nullable()->after('is_contingency');
            }
            if (! Schema::hasColumn('ecf_documents', 'attempts_count')) {
                $table->unsignedSmallInteger('attempts_count')->default(0)->after('contingency_deadline_at');
            }

            $table->index(['company_id', 'environment', 'status'], 'ecf_docs_company_env_status_idx');
            $table->index(['encf'], 'ecf_docs_encf_idx');
        });

        // Backfill company_id on existing ecf_documents safely
        DB::table('ecf_documents')
            ->whereNull('company_id')
            ->orderBy('id')
            ->chunkById(200, function ($docs): void {
                foreach ($docs as $doc) {
                    $companyId = DB::table('invoices')->where('id', $doc->invoice_id)->value('company_id');
                    if ($companyId) {
                        DB::table('ecf_documents')->where('id', $doc->id)->update(['company_id' => $companyId]);
                    }
                }
            });

        if (! Schema::hasTable('ecf_status_logs')) {
            Schema::create('ecf_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('ecf_document_id')->nullable()->constrained('ecf_documents')->cascadeOnDelete();
                $table->string('encf', 40)->nullable();
                $table->string('event_type', 50);
                $table->string('delivery_id', 120)->nullable()->unique();
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40)->nullable();
                $table->string('mseller_status', 50)->nullable();
                $table->json('payload')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['company_id', 'created_at']);
                $table->index(['ecf_document_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('ecf_sequence_voids')) {
            Schema::create('ecf_sequence_voids', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('environment', 20);
                $table->string('void_id', 100)->nullable()->index();
                $table->string('status', 40)->default('pending');
                $table->unsignedInteger('total_voided')->default(0);
                $table->string('fecha_hora_anulacion', 40)->nullable();
                $table->string('file_name', 120)->nullable();
                $table->json('ranges');
                $table->string('reason', 255)->nullable();
                $table->json('dgii_response')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'environment', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ecf_sequence_voids');
        Schema::dropIfExists('ecf_status_logs');

        Schema::table('ecf_documents', function (Blueprint $table) {
            $table->dropIndex('ecf_docs_company_env_status_idx');
            $table->dropIndex('ecf_docs_encf_idx');
            $table->dropConstrainedForeignId('issued_by');
            $table->dropConstrainedForeignId('cash_shift_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn([
                'mseller_status',
                'dgii_track_id',
                'signed_date',
                'signed_xml',
                'dgii_messages',
                'commercial_approval_status',
                'is_contingency',
                'contingency_deadline_at',
                'attempts_count',
            ]);
        });

        if (Schema::hasTable('invoice_items')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->dropColumn(['unit_code', 'good_or_service', 'billing_indicator', 'withholding_itbis', 'withholding_isr']);
            });
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'indicador_nota_credito',
                'foreign_currency',
                'exchange_rate',
                'withholding_itbis',
                'withholding_isr',
                'additional_ecf_data',
                'is_contingency',
                'contingency_type',
                'replaced_ncf',
            ]);
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->dropColumn('hard_max_fiscal_invoices');
        });

        Schema::table('commercial_plans', function (Blueprint $table) {
            $table->dropColumn('hard_max_fiscal_invoices');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'mseller_email',
                'mseller_password',
                'mseller_api_key_testecf',
                'mseller_api_key_certecf',
                'mseller_api_key_ecf',
                'mseller_webhook_secret',
                'mseller_environment',
                'mseller_enabled',
                'mseller_monthly_req_limit',
                'mseller_requests_used_month',
                'mseller_requests_month_key',
                'taxpayer_classification',
                'ecf_certification_status',
                'electronic_issuer_since',
                'contingency_mode',
                'contingency_started_at',
                'contingency_notes',
                'municipio_code',
                'provincia_code',
            ]);
        });
    }
};

