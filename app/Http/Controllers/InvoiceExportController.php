<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyMonthlyInvoiceRecipient;
use App\Models\Invoice;
use App\Models\Station;
use App\Models\User;
use App\Services\AuditService;
use App\Services\InvoiceExportService;
use App\Services\MonthlyInvoiceAutoSendService;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceExportController extends Controller
{
    public function index(Request $request, InvoiceExportService $exports, MonthlyInvoiceAutoSendService $autoSender)
    {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $validated = $this->validateFilters($request, false);
        $filters = $exports->normalizeFilters($validated, $company);
        $isProductionEcfCompany = $exports->companyUsesProductionEcf($company);

        if ($filters['station_id'] !== null) {
            $stationBelongs = Station::query()
                ->where('company_id', $company->id)
                ->whereKey($filters['station_id'])
                ->exists();
            if (! $stationBelongs) {
                $filters['station_id'] = null;
            }
        }

        $summary = $exports->summarize($company, $filters, false);

        $invoices = $exports->buildQuery($company, $filters, false)
            ->with(['sale:id,invoice_id,sale_number,gallons,unit_price,payment_method,payment_reference', 'station:id,name', 'ecfDocument:id,invoice_id,status,mseller_status,security_code'])
            ->orderByDesc('invoices.issued_at')
            ->orderByDesc('invoices.id')
            ->paginate(25)
            ->withQueryString();

        $stations = Station::query()
            ->where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $documentTypes = Invoice::DGII_ECF_TYPES;
        $scopeLabels = InvoiceExportService::SCOPE_LABELS;
        $ecfEnvLabels = InvoiceExportService::ECF_ENV_LABELS;
        $paymentMethods = InvoiceExportService::PAYMENT_METHOD_LABELS;
        $emailPackages = InvoiceExportService::EMAIL_PACKAGES;
        $savedRecipients = $company->monthlyInvoiceRecipients()
            ->orderByDesc('active')
            ->orderBy('id')
            ->get();
        $recentMonthlyDispatches = $company->monthlyInvoiceDispatchLogs()
            ->orderByDesc('period_month')
            ->limit(6)
            ->get();
        $defaultRecipientEmail = $autoSender->defaultRecipientsInput($company);
        $officialSenderEmail = (string) config('mail.from.address', 'info@peguerogas.com');
        $maxConsolidatedPdf = max(10, (int) config('app.invoice_export_pdf_max', InvoiceExportService::MAX_CONSOLIDATED_PDF_INVOICES));

        return view('invoice-exports.index', compact(
            'company',
            'filters',
            'summary',
            'invoices',
            'stations',
            'documentTypes',
            'scopeLabels',
            'ecfEnvLabels',
            'isProductionEcfCompany',
            'paymentMethods',
            'emailPackages',
            'savedRecipients',
            'recentMonthlyDispatches',
            'defaultRecipientEmail',
            'officialSenderEmail',
            'maxConsolidatedPdf',
        ));
    }

    public function prepare(Request $request, InvoiceExportService $exports)
    {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $validated = $this->validateFilters($request, true);
        $filters = $exports->normalizeFilters($validated, $company);

        if ($request->hasSession()) {
            $request->session()->save();
        }

        try {
            $chunk = $exports->preparePdfChunk(
                $company,
                $filters,
                (int) ($validated['after_id'] ?? 0),
                (int) ($validated['render_limit'] ?? 35),
                (float) ($validated['max_seconds'] ?? 5.5)
            );

            return response()->json([
                'ok' => true,
                'period_label' => $exports->periodLabel($filters),
                ...$chunk,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error preparando lote PDF para exportación de facturas.', [
                'company_id' => $company->id,
                'filters' => $validated,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'No se pudieron preparar los PDFs: '.$e->getMessage(),
            ], 500);
        }
    }

    public function downloadZip(Request $request, InvoiceExportService $exports, AuditService $audit)
    {
        return $this->handleExport($request, 'zip', $exports, $audit);
    }

    public function downloadPdf(Request $request, InvoiceExportService $exports, AuditService $audit)
    {
        return $this->handleExport($request, 'pdf', $exports, $audit);
    }

    public function downloadExcel(Request $request, InvoiceExportService $exports, AuditService $audit)
    {
        return $this->handleExport($request, 'excel', $exports, $audit);
    }

    public function sendEmail(
        Request $request,
        InvoiceExportService $exports,
        MonthlyInvoiceAutoSendService $autoSender,
        AuditService $audit
    ) {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $validated = $this->validateFilters($request, false, true);
        $filters = $exports->normalizeFilters($validated, $company);

        if ($filters['station_id'] !== null) {
            $stationBelongs = Station::query()
                ->where('company_id', $company->id)
                ->whereKey($filters['station_id'])
                ->exists();
            if (! $stationBelongs) {
                $filters['station_id'] = null;
            }
        }

        $package = (string) ($validated['email_package'] ?? 'zip_excel');

        if ($request->expectsJson() && $request->hasSession()) {
            $request->session()->save();
        }

        try {
            $result = $exports->sendByEmail(
                company: $company,
                filters: $filters,
                package: $package,
                rawRecipients: $validated['recipient_email'] ?? null,
                includeSummaryCover: $request->boolean('include_summary_cover', true),
                senderNote: $validated['email_note'] ?? null,
                requestedByName: $user->name,
                prebuiltFiles: [
                    'excel' => $validated['prebuilt_excel_file'] ?? null,
                    'zip' => $validated['prebuilt_zip_file'] ?? null,
                    'pdf' => $validated['prebuilt_pdf_file'] ?? null,
                ],
            );

            $shouldSaveRecipients = $request->boolean('save_recipients', true);
            $savedRecipientsList = [];
            if ($shouldSaveRecipients && ! empty($result['recipients'])) {
                $savedModels = $autoSender->rememberRecipients(
                    company: $company,
                    emails: $result['recipients'],
                    userId: $user->id,
                    source: 'manual_send',
                    markSentNow: (bool) $result['ok']
                );
                $savedRecipientsList = array_map(
                    static fn (CompanyMonthlyInvoiceRecipient $r): string => $r->email,
                    $savedModels
                );
                $result['saved_recipients'] = $savedRecipientsList;
            }

            $audit->record($request, 'invoice_export_email', 'invoices', $company, [
                'package' => $result['package'],
                'ok' => $result['ok'],
                'delivery_mode' => $result['delivery_mode'],
                'recipients' => $result['recipients'],
                'saved_for_monthly_auto' => $savedRecipientsList,
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
                'selected_ids_count' => count($filters['invoice_ids']),
                'total_invoices' => $result['total_invoices'],
            ]);

            if ($request->expectsJson()) {
                return response()->json($result, $result['ok'] ? 200 : 422);
            }

            if (! $result['ok']) {
                return back()->withErrors(['export' => $result['message']])->withInput();
            }

            return back()->with('status', '✓ '.$result['message']);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                $firstMessage = collect($e->errors())->flatten()->first() ?: 'Revise los datos de envío por correo.';

                return response()->json([
                    'ok' => false,
                    'message' => $firstMessage,
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error enviando exportación de facturas por correo.', [
                'company_id' => $company->id,
                'package' => $package,
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'No se pudo enviar el correo: '.$e->getMessage(),
                ], 500);
            }

            return back()->withErrors(['export' => 'No se pudo enviar el correo: '.$e->getMessage()])->withInput();
        }
    }

    public function sendTestEmail(Request $request, InvoiceExportService $exports)
    {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $data = $request->validate([
            'recipient_email' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $recipients = $exports->parseRecipients($company, $data['recipient_email'] ?? null);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Indique un correo válido.';

            return response()->json(['ok' => false, 'message' => $msg, 'errors' => $e->errors()], 422);
        }

        $mailer = (string) config('mail.default');
        $host = (string) config("mail.mailers.{$mailer}.host", '');
        $port = (string) config("mail.mailers.{$mailer}.port", '');
        $from = (string) config('mail.from.address', '');

        if (in_array($mailer, ['log', 'array'], true)) {
            return response()->json([
                'ok' => false,
                'message' => "El servidor tiene MAIL_MAILER={$mailer} (no envía correos reales). Configure MAIL_MAILER=smtp en el .env y limpie caché de configuración.",
            ], 422);
        }

        $target = $recipients[0];

        try {
            Mail::raw(
                "Prueba de correo desde el módulo Exportar Facturas de GLP Control.\n\n".
                "Empresa: {$company->legal_name}\n".
                'Fecha: '.now()->format('d/m/Y H:i:s')."\n".
                'Remitente: '.$from."\n".
                'URL configurada: '.config('app.url')."\n\n".
                'Si recibió este mensaje, la conexión SMTP funciona correctamente.',
                static function (Message $message) use ($target, $company): void {
                    $message->to($target)
                        ->subject('Prueba SMTP · '.($company->trade_name ?: $company->legal_name).' · GLP Control');
                }
            );

            return response()->json([
                'ok' => true,
                'message' => "Correo de prueba aceptado por {$host}:{$port} (remitente {$from}) hacia {$target}. Revise Recibidos y Spam.",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Error en prueba rápida de correo SMTP.', [
                'company_id' => $company->id,
                'recipient' => $target,
                'host' => $host,
                'port' => $port,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => "Fallo SMTP ({$host}:{$port}, remitente {$from}): ".$e->getMessage(),
            ], 422);
        }
    }

    public function signedDownload(Request $request, int $company, string $file, InvoiceExportService $exports)
    {
        $user = $request->user();
        $this->authorizeExport($user);
        abort_unless((int) $user->company_id === $company, 403);

        $path = $exports->resolveStoredExportPath($company, $file);
        abort_if($path === null, 404);

        return response()->download($path, basename($path), [
            'Content-Type' => $exports->contentTypeForFileName($file),
        ]);
    }

    public function updateMonthlySchedule(Request $request, AuditService $audit)
    {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $data = $request->validate([
            'monthly_auto_send_enabled' => ['nullable', 'boolean'],
            'monthly_auto_send_package' => ['required', Rule::in(array_keys(InvoiceExportService::EMAIL_PACKAGES))],
            'monthly_auto_send_note' => ['nullable', 'string', 'max:400'],
        ]);

        $company->forceFill([
            'monthly_auto_send_enabled' => $request->boolean('monthly_auto_send_enabled'),
            'monthly_auto_send_package' => (string) $data['monthly_auto_send_package'],
            'monthly_auto_send_window_start' => MonthlyInvoiceAutoSendService::DEFAULT_WINDOW_START,
            'monthly_auto_send_window_end' => MonthlyInvoiceAutoSendService::DEFAULT_WINDOW_END,
            'monthly_auto_send_note' => filled($data['monthly_auto_send_note'] ?? null)
                ? trim((string) $data['monthly_auto_send_note'])
                : null,
        ])->save();

        $audit->record($request, 'invoice_monthly_schedule_updated', 'companies', $company, [
            'enabled' => (bool) $company->monthly_auto_send_enabled,
            'package' => $company->monthly_auto_send_package,
            'window' => "{$company->monthly_auto_send_window_start}-{$company->monthly_auto_send_window_end}",
        ]);

        return back()->with('status', '✓ Configuración de envío automático mensual guardada (Día 1 · 01:00–05:00 AM).');
    }

    public function storeRecipient(
        Request $request,
        InvoiceExportService $exports,
        MonthlyInvoiceAutoSendService $autoSender,
        AuditService $audit
    ) {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $data = $request->validate([
            'email' => ['required', 'string', 'max:500'],
            'label' => ['nullable', 'string', 'max:100'],
        ], [
            'email.required' => 'Ingrese al menos un correo electrónico válido.',
        ]);

        try {
            $parsed = $exports->parseRecipients($company, $data['email']);
        } catch (ValidationException $e) {
            return back()->withErrors(['recipient_add' => collect($e->errors())->flatten()->first() ?: 'Correo inválido.'])->withInput();
        }

        $saved = $autoSender->rememberRecipients(
            company: $company,
            emails: $parsed,
            userId: $user->id,
            source: 'settings',
            markSentNow: false,
            label: $data['label'] ?? null
        );

        $audit->record($request, 'invoice_monthly_recipient_added', 'companies', $company, [
            'emails' => array_map(static fn (CompanyMonthlyInvoiceRecipient $r): string => $r->email, $saved),
        ]);

        return back()->with('status', '✓ Correo(s) guardado(s) para el envío automático mensual todos los días 1.');
    }

    public function toggleRecipient(Request $request, CompanyMonthlyInvoiceRecipient $recipient, AuditService $audit)
    {
        $user = $request->user();
        $this->authorizeExport($user);
        abort_unless((int) $recipient->company_id === (int) $user->company_id, 404);

        $recipient->forceFill(['active' => ! $recipient->active])->save();

        $audit->record($request, 'invoice_monthly_recipient_toggled', 'company_monthly_invoice_recipients', $recipient, [
            'email' => $recipient->email,
            'active' => (bool) $recipient->active,
        ]);

        return back()->with('status', $recipient->active
            ? "✓ Correo {$recipient->email} activado para el envío mensual automático."
            : "Correo {$recipient->email} pausado para el envío mensual automático.");
    }

    public function destroyRecipient(Request $request, CompanyMonthlyInvoiceRecipient $recipient, AuditService $audit)
    {
        $user = $request->user();
        $this->authorizeExport($user);
        abort_unless((int) $recipient->company_id === (int) $user->company_id, 404);

        $email = $recipient->email;
        $company = Company::findOrFail($user->company_id);
        $recipient->delete();

        $audit->record($request, 'invoice_monthly_recipient_deleted', 'companies', $company, [
            'email' => $email,
        ]);

        return back()->with('status', "✓ Correo {$email} eliminado de la lista de envío mensual automático.");
    }

    public function publicSignedDownload(int $company, string $file, InvoiceExportService $exports)
    {
        $path = $exports->resolveStoredExportPath($company, $file);
        abort_if($path === null, 404);

        return response()->download($path, basename($path), [
            'Content-Type' => $exports->contentTypeForFileName($file),
        ]);
    }

    private function handleExport(
        Request $request,
        string $format,
        InvoiceExportService $exports,
        AuditService $audit
    ) {
        $user = $request->user();
        $this->authorizeExport($user);

        $company = Company::findOrFail($user->company_id);
        $validated = $this->validateFilters($request, false);
        $filters = $exports->normalizeFilters($validated, $company);

        if ($filters['station_id'] !== null) {
            $stationBelongs = Station::query()
                ->where('company_id', $company->id)
                ->whereKey($filters['station_id'])
                ->exists();
            if (! $stationBelongs) {
                $filters['station_id'] = null;
            }
        }

        if ($request->expectsJson() && $request->hasSession()) {
            $request->session()->save();
        }

        $existingExcelPath = null;
        if ($format === 'zip' && filled($validated['existing_excel_file'] ?? null)) {
            $candidateExcel = basename(trim((string) $validated['existing_excel_file']));
            if (str_ends_with(strtolower($candidateExcel), '.xlsx')) {
                $existingExcelPath = $exports->resolveStoredExportPath($company->id, $candidateExcel);
            }
        }

        try {
            $result = match ($format) {
                'zip' => $exports->buildZipArchive($company, $filters, $existingExcelPath),
                'pdf' => $exports->buildConsolidatedPdf(
                    $company,
                    $filters,
                    $request->boolean('include_summary_cover', true)
                ),
                'excel' => $exports->buildExcelWorkbook($company, $filters),
            };

            $audit->record($request, "invoice_export_{$format}", 'invoices', $company, [
                'format' => $format,
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
                'scope' => $filters['scope'],
                'ecf_env' => $filters['ecf_env'],
                'document_type' => $filters['document_type'],
                'status' => $filters['status'],
                'payment_method' => $filters['payment_method'],
                'selected_ids_count' => count($filters['invoice_ids']),
                'total_invoices' => $result['total_invoices'],
                'file_name' => $result['file_name'],
            ]);

            if ($request->expectsJson()) {
                $signedUrl = URL::temporarySignedRoute(
                    'invoice-exports.file',
                    now()->addHours(2),
                    ['company' => $company->id, 'file' => $result['file_name']]
                );

                $formatLabel = match ($format) {
                    'zip' => 'Archivo ZIP',
                    'pdf' => 'PDF consolidado',
                    'excel' => 'Libro Excel (.xlsx)',
                };

                $sizeFormatted = $result['size_bytes'] >= 1048576
                    ? number_format($result['size_bytes'] / 1048576, 2).' MB'
                    : number_format(max(1, $result['size_bytes']) / 1024, 1).' KB';

                return response()->json([
                    'ok' => true,
                    'download_url' => $signedUrl,
                    'file_name' => $result['file_name'],
                    'total_invoices' => $result['total_invoices'],
                    'valid_invoices' => $result['valid_invoices'],
                    'voided_invoices' => $result['voided_invoices'],
                    'total_amount' => $result['total_amount'],
                    'size_bytes' => $result['size_bytes'],
                    'message' => sprintf(
                        '%s listo (%d factura%s · %s).',
                        $formatLabel,
                        $result['total_invoices'],
                        $result['total_invoices'] === 1 ? '' : 's',
                        $sizeFormatted
                    ),
                ]);
            }

            return response()->download($result['full_path'], $result['file_name'], [
                'Content-Type' => $exports->contentTypeForFileName($result['file_name']),
            ]);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                $firstMessage = collect($e->errors())->flatten()->first() ?: 'No se pudo generar la exportación.';

                return response()->json([
                    'ok' => false,
                    'message' => $firstMessage,
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error generando exportación de facturas.', [
                'company_id' => $company->id,
                'format' => $format,
                'filters' => $validated,
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'No se pudo generar la exportación: '.$e->getMessage(),
                ], 500);
            }

            return back()->withErrors(['export' => 'No se pudo generar la exportación: '.$e->getMessage()])->withInput();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFilters(Request $request, bool $forBatch, bool $forEmail = false): array
    {
        $rules = [
            'date_from' => ['nullable', 'date'],
            'date_to' => [
                'nullable',
                'date',
                Rule::when(
                    filled($request->input('date_from')) && filled($request->input('date_to')),
                    ['after_or_equal:date_from']
                ),
            ],
            'scope' => ['nullable', Rule::in(array_keys(InvoiceExportService::SCOPE_LABELS))],
            'ecf_env' => ['nullable', Rule::in(array_keys(InvoiceExportService::ECF_ENV_LABELS))],
            'document_type' => ['nullable', Rule::in(array_keys(Invoice::DGII_ECF_TYPES))],
            'status' => ['nullable', Rule::in(['issued', 'voided'])],
            'payment_method' => ['nullable', Rule::in(array_keys(InvoiceExportService::PAYMENT_METHOD_LABELS))],
            'station_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'invoice_ids' => ['nullable'],
            'include_summary_cover' => ['nullable', 'boolean'],
            'existing_excel_file' => ['nullable', 'string', 'max:180'],
        ];

        if ($forBatch) {
            $rules['after_id'] = ['nullable', 'integer', 'min:0'];
            $rules['render_limit'] = ['nullable', 'integer', 'min:1', 'max:80'];
            $rules['max_seconds'] = ['nullable', 'numeric', 'min:1.5', 'max:15'];
        }

        if ($forEmail) {
            $rules['recipient_email'] = ['nullable', 'string', 'max:500'];
            $rules['save_recipients'] = ['nullable', 'boolean'];
            $rules['email_package'] = ['nullable', Rule::in(array_keys(InvoiceExportService::EMAIL_PACKAGES))];
            $rules['email_note'] = ['nullable', 'string', 'max:400'];
            $rules['prebuilt_excel_file'] = ['nullable', 'string', 'max:180'];
            $rules['prebuilt_zip_file'] = ['nullable', 'string', 'max:180'];
            $rules['prebuilt_pdf_file'] = ['nullable', 'string', 'max:180'];
        }

        return $request->validate($rules, [
            'date_to.after_or_equal' => 'La fecha "Hasta" debe ser igual o posterior a la fecha "Desde".',
            'date_from.date' => 'La fecha "Desde" no es válida.',
            'date_to.date' => 'La fecha "Hasta" no es válida.',
        ]);
    }

    private function authorizeExport(?User $user): void
    {
        abort_unless(
            $user && (
                $user->can('reports.view')
                || $user->can('invoice_control.authorize')
                || $user->can('company.fiscal_manage')
            ),
            403
        );
    }
}
