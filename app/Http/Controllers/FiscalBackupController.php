<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\AuditService;
use App\Services\FiscalBackupService;
use App\Services\MonthlyInvoiceAutoSendService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

class FiscalBackupController extends Controller
{
    public function prepareCompanyBackup(Request $request, FiscalBackupService $backups)
    {
        abort_unless($request->user()->can('company.fiscal_manage') || $request->user()->can('company.view'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        return $this->handlePrepare($request, $company, $backups);
    }

    public function prepareMasterBackup(Request $request, Company $company, FiscalBackupService $backups)
    {
        abort_unless((bool) $request->user()?->is_master, 403);

        return $this->handlePrepare($request, $company, $backups);
    }

    public function downloadCompanyBackup(Request $request, FiscalBackupService $backups, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage') || $request->user()->can('company.view'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        return $this->handleAction($request, $company, 'download', $backups, $audit);
    }

    public function emailCompanyBackup(Request $request, FiscalBackupService $backups, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage') || $request->user()->can('company.update'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        return $this->handleAction($request, $company, 'email', $backups, $audit);
    }

    public function downloadMasterBackup(Request $request, Company $company, FiscalBackupService $backups, AuditService $audit)
    {
        abort_unless((bool) $request->user()?->is_master, 403);

        return $this->handleAction($request, $company, 'download', $backups, $audit);
    }

    public function emailMasterBackup(Request $request, Company $company, FiscalBackupService $backups, AuditService $audit)
    {
        abort_unless((bool) $request->user()?->is_master, 403);

        return $this->handleAction($request, $company, 'email', $backups, $audit);
    }

    public function signedDownload(Request $request, int $company, string $file, FiscalBackupService $backups)
    {
        $path = $backups->resolveStoredBackupPath($company, $file);
        abort_if($path === null, 404);

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/zip',
        ]);
    }

    private function handlePrepare(Request $request, Company $company, FiscalBackupService $backups)
    {
        $data = $this->validateBackupRequest($request, true);
        [$from, $to] = $this->resolveRequestedDates($data);

        try {
            $chunk = $backups->preparePdfChunk(
                $company,
                $from,
                $to,
                (int) ($data['after_id'] ?? 0),
                (int) ($data['render_limit'] ?? 15)
            );

            return response()->json([
                'ok' => true,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'from_label' => $from->format('d/m/Y'),
                'to_label' => $to->format('d/m/Y'),
                ...$chunk,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error preparando lote de respaldo fiscal.', [
                'company_id' => $company->id,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'after_id' => $data['after_id'] ?? 0,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'No se pudieron preparar los comprobantes: '.$e->getMessage(),
            ], 500);
        }
    }

    private function handleAction(
        Request $request,
        Company $company,
        string $mode,
        FiscalBackupService $backups,
        AuditService $audit
    ) {
        $data = $this->validateBackupRequest($request);
        [$from, $to] = $this->resolveRequestedDates($data);

        try {
            if ($mode === 'download') {
                $archive = $backups->buildArchive($company, $from, $to);
                $audit->record($request, 'fiscal_backup_downloaded', 'companies', $company, [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                    'total_invoices' => $archive['total_invoices'],
                    'file_name' => $archive['file_name'],
                ]);

                if ($request->expectsJson()) {
                    $signedDownloadUrl = URL::temporarySignedRoute(
                        'backups.signed-download',
                        now()->addHours(2),
                        ['company' => $company->id, 'file' => $archive['file_name']]
                    );

                    return response()->json([
                        'ok' => true,
                        'download_url' => $signedDownloadUrl,
                        'file_name' => $archive['file_name'],
                        'total_invoices' => $archive['total_invoices'],
                        'valid_invoices' => $archive['valid_invoices'],
                        'voided_invoices' => $archive['voided_invoices'],
                        'total_amount' => $archive['total_amount'],
                        'size_bytes' => $archive['size_bytes'],
                        'message' => sprintf(
                            'ZIP listo (%d comprobantes · %s).',
                            $archive['total_invoices'],
                            $archive['size_bytes'] >= 1048576
                                ? number_format($archive['size_bytes'] / 1048576, 2).' MB'
                                : number_format(max(1, $archive['size_bytes']) / 1024, 1).' KB'
                        ),
                    ]);
                }

                return response()->download($archive['full_path'], $archive['file_name'], [
                    'Content-Type' => 'application/zip',
                ]);
            }

            $explicit = filled($data['recipient_email'] ?? null) ? [trim((string) $data['recipient_email'])] : null;
            $result = $backups->sendPeriodBackup(
                $company,
                $from,
                $to,
                'Solicitud Manual de Respaldo Contable',
                false,
                $explicit
            );

            if ($result['ok'] && ! empty($result['recipients'])) {
                app(MonthlyInvoiceAutoSendService::class)->rememberRecipients(
                    company: $company,
                    emails: $result['recipients'],
                    userId: $request->user()?->id,
                    source: 'manual_backup',
                    markSentNow: true
                );
            }

            $audit->record($request, 'fiscal_backup_emailed', 'companies', $company, [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'ok' => $result['ok'],
                'delivery_mode' => $result['delivery_mode'],
                'recipients' => $result['recipients'],
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => $result['ok'],
                    'message' => $result['message'],
                    'delivery_mode' => $result['delivery_mode'],
                    'recipients' => $result['recipients'],
                    'signed_url' => $result['signed_url'],
                ], $result['ok'] ? 200 : 422);
            }

            if (! $result['ok']) {
                return back()->withErrors(['backup' => $result['message']])->withInput();
            }

            return back()->with('status', '✓ '.$result['message']);
        } catch (\Throwable $e) {
            Log::error('Error procesando respaldo fiscal contable.', [
                'company_id' => $company->id,
                'mode' => $mode,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'No se pudo procesar el respaldo: '.$e->getMessage(),
                ], 500);
            }

            return back()->withErrors(['backup' => 'No se pudo procesar el respaldo: '.$e->getMessage()])->withInput();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBackupRequest(Request $request, bool $forBatch = false): array
    {
        $rules = [
            'period_mode' => ['nullable', 'in:month,range'],
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'date_from' => ['nullable', 'date'],
            'date_to' => [
                'nullable',
                'date',
                Rule::when(
                    filled($request->input('date_from')) && filled($request->input('date_to')),
                    ['after_or_equal:date_from']
                ),
            ],
            'recipient_email' => ['nullable', 'email', 'max:255'],
        ];

        if ($forBatch) {
            $rules['after_id'] = ['nullable', 'integer', 'min:0'];
            $rules['render_limit'] = ['nullable', 'integer', 'min:1', 'max:40'];
        }

        return $request->validate($rules, [
            'date_to.after_or_equal' => 'La fecha "Hasta" debe ser igual o posterior a la fecha "Desde".',
            'date_from.date' => 'La fecha "Desde" no es válida.',
            'date_to.date' => 'La fecha "Hasta" no es válida.',
            'month.regex' => 'El mes debe tener el formato YYYY-MM.',
            'recipient_email.email' => 'Ingrese un correo electrónico válido para enviar el respaldo.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveRequestedDates(array $data): array
    {
        $hasFrom = filled($data['date_from'] ?? null);
        $hasTo = filled($data['date_to'] ?? null);

        if ($hasFrom || $hasTo) {
            $fromDate = Carbon::parse((string) ($hasFrom ? $data['date_from'] : $data['date_to']))->startOfDay();
            $toDate = Carbon::parse((string) ($hasTo ? $data['date_to'] : $data['date_from']))->endOfDay();

            return [$fromDate, $toDate];
        }

        if (filled($data['month'] ?? null)) {
            $anchor = Carbon::createFromFormat('Y-m', (string) $data['month'])->startOfMonth();

            return [$anchor->copy()->startOfMonth()->startOfDay(), $anchor->copy()->endOfMonth()->endOfDay()];
        }

        return [now()->startOfMonth()->startOfDay(), now()->endOfMonth()->endOfDay()];
    }
}
