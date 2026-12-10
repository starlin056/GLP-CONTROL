<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Notifications\LicenseRenewalBackupNotification;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use ZipArchive;

/**
 * Genera y distribuye respaldos fiscales en ZIP organizados por Mes -> Tipo de Comprobante -> PDF + CSV contable.
 */
class FiscalBackupService
{
    public const MAX_EMAIL_ATTACHMENT_BYTES = 15 * 1024 * 1024; // 15 MB límite seguro SMTP

    public const MONTH_NAMES_ES = [
        1 => 'Enero',
        2 => 'Febrero',
        3 => 'Marzo',
        4 => 'Abril',
        5 => 'Mayo',
        6 => 'Junio',
        7 => 'Julio',
        8 => 'Agosto',
        9 => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    public const TYPE_FOLDER_NAMES = [
        'E31' => 'E31_Credito_Fiscal_Electronico',
        'E32' => 'E32_Consumo_Electronico',
        'E33' => 'E33_Nota_Debito_Electronica',
        'E34' => 'E34_Nota_Credito_Electronica',
        'E41' => 'E41_Compras_Electronicas',
        'E43' => 'E43_Gastos_Menores_Electronico',
        'E44' => 'E44_Regimenes_Especiales_Electronico',
        'E45' => 'E45_Gubernamental_Electronico',
        'E46' => 'E46_Exportaciones_Electronico',
        'E47' => 'E47_Pagos_Exterior_Electronico',
        'B01' => 'B01_Credito_Fiscal_Contingencia',
        'B02' => 'B02_Consumo_Contingencia',
        'B04' => 'B04_Nota_Credito_Contingencia',
        'B14' => 'B14_Regimenes_Especiales_Contingencia',
        'B15' => 'B15_Gubernamental_Contingencia',
    ];

    public const PDF_CACHE_ECF_COLUMNS = 'id,invoice_id,environment,status,mseller_status,security_code,internal_track_id,dgii_track_id,signed_date,sent_at,qr_url,updated_at';

    private ?string $riTemplateVersion = null;

    /** @var array<string, bool> */
    private array $verifiedDirectories = [];

    public function __construct(private readonly InvoiceService $invoiceService) {}

    /**
     * Calcula el rango contable desde el día 1 del mes del ciclo anterior hasta ahora.
     *
     * @return array{from: Carbon, to: Carbon}
     */
    public function resolveRenewalPeriodRange(?CarbonInterface $previousCycleStart = null): array
    {
        $to = now();
        $anchor = $previousCycleStart ? Carbon::instance($previousCycleStart) : $to->copy()->startOfMonth();
        $from = $anchor->copy()->startOfMonth()->startOfDay();

        if ($from->gt($to)) {
            $from = $to->copy()->startOfMonth()->startOfDay();
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * Genera el ZIP de respaldo fiscal organizado por YYYY-MM_Mes / Tipo_Comprobante / RI_*.pdf.
     *
     * @return array{
     *   file_name: string,
     *   relative_path: string,
     *   full_path: string,
     *   size_bytes: int,
     *   from: Carbon,
     *   to: Carbon,
     *   total_invoices: int,
     *   valid_invoices: int,
     *   voided_invoices: int,
     *   total_amount: float,
     *   total_tax: float,
     *   by_month: array<string, array{
     *     month_key: string,
     *     folder_name: string,
     *     label: string,
     *     count: int,
     *     valid_count: int,
     *     voided_count: int,
     *     subtotal: float,
     *     tax: float,
     *     total: float,
     *     by_type: array<string, array{type: string, label: string, count: int, valid_count: int, voided_count: int, subtotal: float, tax: float, total: float}>
     *   }>
     * }
     */
    public function buildArchive(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión ZipArchive de PHP no está habilitada en el servidor.');
        }

        $this->ensureDompdfTempDirectory();

        $start = Carbon::instance($from)->copy()->startOfDay();
        $end = Carbon::instance($to)->copy()->endOfDay();

        $rncDigits = preg_replace('/\D+/', '', (string) $company->tax_id) ?: ('company_'.$company->id);
        $fromTag = $start->format('Y-m');
        $toTag = $end->format('Y-m');
        $periodSlug = $fromTag === $toTag ? $fromTag : "{$fromTag}_al_{$toTag}";
        $stamp = now()->format('Ymd_His');

        $directory = "backups/company_{$company->id}";
        Storage::disk('local')->makeDirectory($directory);

        $fileName = "respaldo-fiscal-{$rncDigits}-{$periodSlug}-{$stamp}.zip";
        $relativePath = "{$directory}/{$fileName}";
        $fullPath = Storage::disk('local')->path($relativePath);

        $this->ensureWritableDirectory(dirname($fullPath), 'respaldos ZIP');
        $this->pruneOldBackups($directory, 30);

        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        $zip = new ZipArchive();
        $openResult = $zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new RuntimeException("No se pudo crear el archivo ZIP de respaldo en {$fullPath} (código ZipArchive {$openResult}).");
        }
        $zipOpened = true;

        $monthlySummary = [];
        $monthlyCsvRows = [];
        $usedEntryPaths = [];
        $entriesSinceFlush = 0;
        $batchFlushLimit = 120;
        $totalInvoices = 0;
        $validInvoices = 0;
        $voidedInvoices = 0;
        $grandSubtotal = 0.0;
        $grandTax = 0.0;
        $grandTotal = 0.0;

        try {
            Invoice::query()
                ->with(['company', 'station', 'items', 'ecfDocument', 'referencedInvoice', 'fiscalAuthorization', 'template', 'issuer'])
                ->where('company_id', $company->id)
                ->whereBetween('issued_at', [$start, $end])
                ->orderBy('id')
                ->chunkById(100, function ($invoices) use (
                    $company,
                    $zip,
                    $fullPath,
                    &$zipOpened,
                    $rncDigits,
                    &$monthlySummary,
                    &$monthlyCsvRows,
                    &$usedEntryPaths,
                    &$entriesSinceFlush,
                    $batchFlushLimit,
                    &$totalInvoices,
                    &$validInvoices,
                    &$voidedInvoices,
                    &$grandSubtotal,
                    &$grandTax,
                    &$grandTotal
                ): void {
                    foreach ($invoices as $invoice) {
                        $issuedAt = $invoice->issued_at ? Carbon::instance($invoice->issued_at) : now();
                        $monthKey = $issuedAt->format('Y-m');
                        $monthNumber = (int) $issuedAt->format('n');
                        $monthName = self::MONTH_NAMES_ES[$monthNumber] ?? $issuedAt->format('m');
                        $monthFolder = "{$monthKey}_{$monthName}";

                        $docType = strtoupper(trim((string) $invoice->document_type ?: 'OTR'));
                        $typeFolder = self::TYPE_FOLDER_NAMES[$docType] ?? "{$docType}_Comprobantes";
                        $typeLabel = $invoice->documentTypeLabel();

                        $isVoided = $invoice->status === 'voided';
                        $safeNcf = preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $invoice->ncf) ?: ('INV'.$invoice->id);
                        $basePdfName = "RI_{$rncDigits}_{$safeNcf}_{$issuedAt->format('Y-m-d')}".($isVoided ? '_ANULADA' : '');
                        $entryPath = "{$monthFolder}/{$typeFolder}/{$basePdfName}.pdf";
                        if (isset($usedEntryPaths[$entryPath])) {
                            $entryPath = "{$monthFolder}/{$typeFolder}/{$basePdfName}_{$invoice->id}.pdf";
                        }
                        $usedEntryPaths[$entryPath] = true;

                        $pdfInfo = $this->getOrRenderInvoicePdfPath($company, $invoice);
                        if (! $zip->addFile($pdfInfo['path'], $entryPath)) {
                            throw new RuntimeException("No se pudo agregar {$entryPath} al ZIP de respaldo.");
                        }
                        $entriesSinceFlush++;

                        if ($entriesSinceFlush >= $batchFlushLimit) {
                            $zip->close();
                            $zipOpened = false;
                            $reopen = $zip->open($fullPath, ZipArchive::CREATE);
                            if ($reopen !== true) {
                                throw new RuntimeException("No se pudo reabrir el archivo ZIP de respaldo tras lote (código {$reopen}).");
                            }
                            $zipOpened = true;
                            $entriesSinceFlush = 0;
                        }

                        if (! isset($monthlySummary[$monthKey])) {
                            $monthlySummary[$monthKey] = [
                                'month_key' => $monthKey,
                                'folder_name' => $monthFolder,
                                'label' => "{$monthName} {$issuedAt->format('Y')}",
                                'count' => 0,
                                'valid_count' => 0,
                                'voided_count' => 0,
                                'subtotal' => 0.0,
                                'tax' => 0.0,
                                'total' => 0.0,
                                'by_type' => [],
                            ];
                            $monthlyCsvRows[$monthKey] = [];
                        }

                        if (! isset($monthlySummary[$monthKey]['by_type'][$docType])) {
                            $monthlySummary[$monthKey]['by_type'][$docType] = [
                                'type' => $docType,
                                'label' => $typeLabel,
                                'count' => 0,
                                'valid_count' => 0,
                                'voided_count' => 0,
                                'subtotal' => 0.0,
                                'tax' => 0.0,
                                'total' => 0.0,
                            ];
                        }

                        $sub = (float) $invoice->subtotal;
                        $tax = (float) $invoice->tax;
                        $tot = (float) $invoice->total;

                        $totalInvoices++;
                        $monthlySummary[$monthKey]['count']++;
                        $monthlySummary[$monthKey]['by_type'][$docType]['count']++;

                        if ($isVoided) {
                            $voidedInvoices++;
                            $monthlySummary[$monthKey]['voided_count']++;
                            $monthlySummary[$monthKey]['by_type'][$docType]['voided_count']++;
                        } else {
                            $validInvoices++;
                            $monthlySummary[$monthKey]['valid_count']++;
                            $monthlySummary[$monthKey]['by_type'][$docType]['valid_count']++;

                            $grandSubtotal += $sub;
                            $grandTax += $tax;
                            $grandTotal += $tot;

                            $monthlySummary[$monthKey]['subtotal'] += $sub;
                            $monthlySummary[$monthKey]['tax'] += $tax;
                            $monthlySummary[$monthKey]['total'] += $tot;

                            $monthlySummary[$monthKey]['by_type'][$docType]['subtotal'] += $sub;
                            $monthlySummary[$monthKey]['by_type'][$docType]['tax'] += $tax;
                            $monthlySummary[$monthKey]['by_type'][$docType]['total'] += $tot;
                        }

                        $monthlyCsvRows[$monthKey][] = [
                            (string) $invoice->ncf,
                            $docType,
                            $issuedAt->format('Y-m-d H:i:s'),
                            (string) ($invoice->customer_name ?: 'Consumidor final'),
                            (string) ($invoice->customer_tax_id ?: ''),
                            $isVoided ? 'ANULADA' : 'EMITIDA',
                            (string) ($invoice->payment_condition ?: 'cash'),
                            number_format($sub, 2, '.', ''),
                            number_format($tax, 2, '.', ''),
                            number_format($tot, 2, '.', ''),
                            (string) ($invoice->ecfDocument?->security_code ?: ''),
                            (string) ($invoice->ecfDocument?->dgii_track_id ?: ($invoice->ecfDocument?->internal_track_id ?: '')),
                            $entryPath,
                        ];
                    }
                });

            ksort($monthlySummary);

            foreach ($monthlySummary as $monthKey => $monthData) {
                $rows = $monthlyCsvRows[$monthKey] ?? [];
                usort($rows, static fn (array $a, array $b): int => strcmp((string) $a[2], (string) $b[2]) ?: strcmp((string) $a[0], (string) $b[0]));

                $indexCsv = $this->encodeCsv(
                    ['NCF', 'TIPO', 'FECHA_EMISION', 'CLIENTE', 'RNC_CEDULA', 'ESTADO', 'CONDICION_PAGO', 'SUBTOTAL_DOP', 'ITBIS_DOP', 'TOTAL_DOP', 'CODIGO_SEGURIDAD_DGII', 'TRACK_ID_DGII', 'ARCHIVO_PDF'],
                    $rows
                );
                $zip->addFromString("{$monthData['folder_name']}/INDICE_{$monthKey}.csv", $indexCsv);
            }

            $summaryRows = [];
            foreach ($monthlySummary as $monthKey => $monthData) {
                ksort($monthData['by_type']);
                $monthlySummary[$monthKey]['by_type'] = $monthData['by_type'];
                foreach ($monthData['by_type'] as $typeRow) {
                    $summaryRows[] = [
                        $monthKey,
                        $monthData['label'],
                        $typeRow['type'],
                        $typeRow['label'],
                        $typeRow['count'],
                        $typeRow['valid_count'],
                        $typeRow['voided_count'],
                        number_format($typeRow['subtotal'], 2, '.', ''),
                        number_format($typeRow['tax'], 2, '.', ''),
                        number_format($typeRow['total'], 2, '.', ''),
                    ];
                }
            }

            $summaryRows[] = [
                'TOTAL_GENERAL',
                $start->format('d/m/Y').' al '.$end->format('d/m/Y'),
                'TODOS',
                'Totales Netos (excluye anuladas)',
                $totalInvoices,
                $validInvoices,
                $voidedInvoices,
                number_format($grandSubtotal, 2, '.', ''),
                number_format($grandTax, 2, '.', ''),
                number_format($grandTotal, 2, '.', ''),
            ];

            $zip->addFromString(
                'RESUMEN_CONTABLE_GENERAL.csv',
                $this->encodeCsv(
                    ['MES', 'MES_NOMBRE', 'TIPO_COMPROBANTE', 'DESCRIPCION_TIPO', 'CANTIDAD_TOTAL', 'CANTIDAD_VALIDAS', 'CANTIDAD_ANULADAS', 'SUBTOTAL_DOP', 'ITBIS_DOP', 'TOTAL_DOP'],
                    $summaryRows
                )
            );

            $zip->close();
            $zipOpened = false;
        } finally {
            if ($zipOpened) {
                @$zip->close();
            }
        }

        $sizeBytes = file_exists($fullPath) ? (int) filesize($fullPath) : 0;

        return [
            'file_name' => $fileName,
            'relative_path' => $relativePath,
            'full_path' => $fullPath,
            'size_bytes' => $sizeBytes,
            'from' => $start,
            'to' => $end,
            'total_invoices' => $totalInvoices,
            'valid_invoices' => $validInvoices,
            'voided_invoices' => $voidedInvoices,
            'total_amount' => round($grandTotal, 2),
            'total_tax' => round($grandTax, 2),
            'by_month' => $monthlySummary,
        ];
    }

    /**
     * Pre-renderiza en lotes cortos los PDFs faltantes para el rango, evitando timeouts HTTP en hosting compartido.
     *
     * @return array{total: int, completed: int, remaining: int, last_id: int, rendered_now: int, cache_hits: int, done: bool}
     */
    public function preparePdfChunk(
        Company $company,
        CarbonInterface $from,
        CarbonInterface $to,
        int $afterId = 0,
        int $renderLimit = 15
    ): array {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $this->ensureDompdfTempDirectory();

        $start = Carbon::instance($from)->copy()->startOfDay();
        $end = Carbon::instance($to)->copy()->endOfDay();

        $baseQuery = Invoice::query()
            ->where('company_id', $company->id)
            ->whereBetween('issued_at', [$start, $end]);

        $total = (clone $baseQuery)->count();
        if ($total === 0) {
            return [
                'total' => 0,
                'completed' => 0,
                'remaining' => 0,
                'last_id' => $afterId,
                'rendered_now' => 0,
                'cache_hits' => 0,
                'done' => true,
            ];
        }

        $renderLimit = max(1, min(40, $renderLimit));
        $lastId = $afterId;
        $renderedNow = 0;
        $cacheHits = 0;

        $candidates = (clone $baseQuery)
            ->with(['company', 'station', 'items', 'ecfDocument', 'referencedInvoice', 'fiscalAuthorization', 'template', 'issuer'])
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(150)
            ->get();

        foreach ($candidates as $invoice) {
            $res = $this->getOrRenderInvoicePdfPath($company, $invoice);
            $lastId = (int) $invoice->id;
            if ($res['hit']) {
                $cacheHits++;
            } else {
                $renderedNow++;
            }

            if ($renderedNow >= $renderLimit) {
                break;
            }
        }

        $remaining = (clone $baseQuery)->where('id', '>', $lastId)->count();
        $completed = max(0, $total - $remaining);

        return [
            'total' => $total,
            'completed' => $completed,
            'remaining' => $remaining,
            'last_id' => $lastId,
            'rendered_now' => $renderedNow,
            'cache_hits' => $cacheHits,
            'done' => $remaining === 0,
        ];
    }

    /**
     * Genera y envía por correo el respaldo fiscal en ZIP (adjunto <= 15 MB o enlace firmado 7 días > 15 MB).
     *
     * @param  array<int, string>|null  $explicitRecipients
     * @return array{ok: bool, sent: bool, skipped: bool, delivery_mode: string, recipients: array<int, string>, archive: ?array, signed_url: ?string, message: string}
     */
    public function sendPeriodBackup(
        Company $company,
        CarbonInterface $from,
        CarbonInterface $to,
        string $reason = 'Respaldo Fiscal Contable',
        bool $skipIfEmpty = false,
        ?array $explicitRecipients = null
    ): array {
        $recipients = $this->resolveBackupRecipients($company, $explicitRecipients);
        if ($recipients === []) {
            return [
                'ok' => false,
                'sent' => false,
                'skipped' => true,
                'delivery_mode' => 'none',
                'recipients' => [],
                'archive' => null,
                'signed_url' => null,
                'message' => 'La empresa no tiene correos válidos configurados para recibir respaldos.',
            ];
        }

        $archive = $this->buildArchive($company, $from, $to);
        if ($skipIfEmpty && $archive['total_invoices'] === 0) {
            if (file_exists($archive['full_path'])) {
                @unlink($archive['full_path']);
            }

            return [
                'ok' => true,
                'sent' => false,
                'skipped' => true,
                'delivery_mode' => 'skipped_empty',
                'recipients' => $recipients,
                'archive' => $archive,
                'signed_url' => null,
                'message' => 'No se encontraron comprobantes emitidos en el período; envío omitido.',
            ];
        }

        $attachDirectly = $archive['size_bytes'] > 0 && $archive['size_bytes'] <= self::MAX_EMAIL_ATTACHMENT_BYTES;
        $signedUrl = URL::temporarySignedRoute(
            'backups.signed-download',
            now()->addDays(7),
            ['company' => $company->id, 'file' => $archive['file_name']]
        );
        $deliveryMode = $attachDirectly ? 'attachment' : 'signed_link';

        $notification = new LicenseRenewalBackupNotification(
            company: $company,
            archive: $archive,
            reason: $reason,
            attachArchive: $attachDirectly,
            signedDownloadUrl: $signedUrl
        );

        foreach ($recipients as $recipient) {
            $lastError = null;
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    Notification::route('mail', $recipient)->notifyNow($notification);
                    $lastError = null;
                    break;
                } catch (\Throwable $e) {
                    $lastError = $e;
                    if ($attempt < 2) {
                        usleep(600000);
                    }
                }
            }

            if ($lastError !== null) {
                Log::warning('Error enviando correo de respaldo fiscal.', [
                    'company_id' => $company->id,
                    'recipient' => $recipient,
                    'file' => $archive['file_name'],
                    'error' => $lastError->getMessage(),
                ]);

                return [
                    'ok' => false,
                    'sent' => false,
                    'skipped' => false,
                    'delivery_mode' => $deliveryMode,
                    'recipients' => $recipients,
                    'archive' => $archive,
                    'signed_url' => $signedUrl,
                    'message' => 'No se pudo enviar el respaldo por SMTP: '.$lastError->getMessage(),
                ];
            }
        }

        return [
            'ok' => true,
            'sent' => true,
            'skipped' => false,
            'delivery_mode' => $deliveryMode,
            'recipients' => $recipients,
            'archive' => $archive,
            'signed_url' => $signedUrl,
            'message' => sprintf(
                'Respaldo fiscal enviado (%d comprobantes, %s) a: %s.',
                $archive['total_invoices'],
                $attachDirectly ? 'ZIP adjunto directo' : 'enlace seguro válido 7 días',
                implode(', ', $recipients)
            ),
        ];
    }

    /**
     * Resuelve los destinatarios de respaldo contable sin duplicados.
     *
     * @param  array<int, string>|null  $explicitRecipients
     * @return array<int, string>
     */
    public function resolveBackupRecipients(Company $company, ?array $explicitRecipients = null): array
    {
        $candidates = $explicitRecipients ?? [];
        if ($candidates === []) {
            $candidates[] = $company->backup_email;
            $candidates[] = $company->email;

            $adminEmails = $company->users()
                ->where('active', true)
                ->whereHas('roleRelation', fn ($q) => $q->whereIn('slug', ['owner', 'admin', 'company_admin', 'administrator']))
                ->limit(2)
                ->pluck('email')
                ->all();

            foreach ($adminEmails as $email) {
                $candidates[] = $email;
            }
        }

        $clean = [];
        $seen = [];
        foreach ($candidates as $email) {
            $trimmed = trim((string) $email);
            if ($trimmed === '' || ! filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $lower = mb_strtolower($trimmed, 'UTF-8');
            if (isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;
            $clean[] = $trimmed;
        }

        return $clean;
    }

    public function resolveStoredBackupPath(int $companyId, string $fileName): ?string
    {
        $clean = basename(trim($fileName));
        if (! str_starts_with($clean, 'respaldo-fiscal-') || ! str_ends_with(strtolower($clean), '.zip')) {
            return null;
        }

        $relativePath = "backups/company_{$companyId}/{$clean}";
        if (! Storage::disk('local')->exists($relativePath)) {
            return null;
        }

        return Storage::disk('local')->path($relativePath);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float>>  $rows
     */
    private function encodeCsv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $content = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $content;
    }

    /**
     * Calcula la ruta determinística del PDF RI en caché en disco sin mutar archivos.
     * IMPORTANTE: NO incluye `companies.updated_at` ni `ecf_documents.updated_at` porque
     * las ventas en vivo actualizan `companies.mseller_requests_used_month` cada minuto
     * y eso invalidaría toda la caché en pleno proceso de exportación.
     */
    public function resolveInvoicePdfCachePath(Company $company, Invoice $invoice): string
    {
        $cacheDir = Storage::disk('local')->path("backups/cache/company_{$company->id}");

        $hash = substr(sha1(implode('|', [
            $this->resolveRiTemplateVersion(),
            (string) $invoice->id,
            (string) ($invoice->updated_at?->timestamp ?? ''),
            (string) $invoice->status,
            (string) ($invoice->voided_at?->timestamp ?? ''),
            (string) $invoice->ncf,
            (string) $invoice->total,
            (string) ($invoice->customer_tax_id ?? ''),
            (string) ($invoice->invoice_template_id ?? ''),
            (string) ($invoice->template?->updated_at?->timestamp ?? ''),
            (string) ($invoice->ecfDocument?->status ?? ''),
            (string) ($invoice->ecfDocument?->security_code ?? ''),
            (string) ($invoice->ecfDocument?->signed_date ?? ''),
            (string) ($invoice->ecfDocument?->sent_at?->timestamp ?? ''),
            (string) ($invoice->ecfDocument?->qr_url ?? ''),
            (string) ($invoice->ecfDocument?->internal_track_id ?? ''),
            (string) ($invoice->ecfDocument?->mseller_status ?? ''),
            (string) ($invoice->ecfDocument?->dgii_track_id ?? ''),
            (string) ($company->tax_id ?? ''),
            (string) ($company->legal_name ?? ''),
            (string) ($company->trade_name ?? ''),
            (string) ($company->address ?? ''),
            (string) ($company->phone ?? ''),
            (string) ($company->logo_path ?? ''),
        ])), 0, 12);

        return "{$cacheDir}/inv_{$invoice->id}_{$hash}.pdf";
    }

    /**
     * Verifica en O(1) si el PDF RI ya existe en caché en disco sin cargar relaciones pesadas.
     */
    public function isInvoicePdfCached(Company $company, Invoice $invoice): bool
    {
        $cachePath = $this->resolveInvoicePdfCachePath($company, $invoice);

        return is_file($cachePath) && (@filesize($cachePath) ?: 0) > 200;
    }

    /**
     * Renderiza (o recupera de caché en disco) el PDF oficial RI de una factura.
     *
     * @return array{path: string, hit: bool}
     */
    public function ensureCachedInvoicePdf(Company $company, Invoice $invoice): array
    {
        $this->ensureDompdfTempDirectory();

        return $this->getOrRenderInvoicePdfPath($company, $invoice);
    }

    /**
     * @return array{path: string, hit: bool}
     */
    private function getOrRenderInvoicePdfPath(Company $company, Invoice $invoice): array
    {
        $cacheDir = Storage::disk('local')->path("backups/cache/company_{$company->id}");
        $this->ensureWritableDirectory($cacheDir, 'caché PDF de respaldos');

        $cachePath = $this->resolveInvoicePdfCachePath($company, $invoice);
        if (is_file($cachePath) && (@filesize($cachePath) ?: 0) > 200) {
            return ['path' => $cachePath, 'hit' => true];
        }

        try {
            $pdfBytes = $this->invoiceService->renderRiPdf($invoice);
        } catch (\Throwable $e) {
            throw new RuntimeException("Error generando PDF del comprobante {$invoice->ncf} (#{$invoice->id}): {$e->getMessage()}", 0, $e);
        } finally {
            if (class_exists(\Dompdf\Image\Cache::class)) {
                \Dompdf\Image\Cache::clear();
            }
        }

        foreach (@glob("{$cacheDir}/inv_{$invoice->id}_*.pdf") ?: [] as $stale) {
            if ($stale !== $cachePath) {
                @unlink($stale);
            }
        }

        $tmpPath = $cachePath.'.'.bin2hex(random_bytes(4)).'.tmp';
        $written = @file_put_contents($tmpPath, $pdfBytes, LOCK_EX);
        if ($written === false || ! @rename($tmpPath, $cachePath)) {
            @unlink($tmpPath);
            if (@file_put_contents($cachePath, $pdfBytes, LOCK_EX) === false) {
                throw new RuntimeException("No se pudo guardar en caché el PDF {$cachePath}.");
            }
        }

        return ['path' => $cachePath, 'hit' => false];
    }

    private function resolveRiTemplateVersion(): string
    {
        if ($this->riTemplateVersion !== null) {
            return $this->riTemplateVersion;
        }

        $riViewPath = resource_path('views/invoices/ri_pdf.blade.php');
        $mtime = @filemtime($riViewPath);

        return $this->riTemplateVersion = 'v3-'.($mtime !== false ? (string) $mtime : '0');
    }

    private function ensureDompdfTempDirectory(): void
    {
        $this->ensureWritableDirectory(storage_path('app/dompdf'), 'temporales Dompdf');
    }

    private function ensureWritableDirectory(string $path, string $label): void
    {
        if (isset($this->verifiedDirectories[$path])) {
            return;
        }

        if (! is_dir($path) && ! @mkdir($path, 0755, true) && ! is_dir($path)) {
            throw new RuntimeException("No se pudo crear el directorio de {$label}: {$path}");
        }

        if (! is_writable($path)) {
            @chmod($path, 0755);
        }

        if (! is_writable($path)) {
            throw new RuntimeException("El directorio de {$label} no tiene permisos de escritura: {$path}");
        }

        $this->verifiedDirectories[$path] = true;
    }

    private function pruneOldBackups(string $directory, int $retentionDays): void
    {
        $cutoff = now()->subDays($retentionDays)->getTimestamp();
        foreach (Storage::disk('local')->files($directory) as $file) {
            if (! str_ends_with(strtolower($file), '.zip')) {
                continue;
            }
            try {
                if (Storage::disk('local')->lastModified($file) < $cutoff) {
                    Storage::disk('local')->delete($file);
                }
            } catch (\Throwable) {
                // No bloquear generación por limpieza secundaria
            }
        }
    }
}
