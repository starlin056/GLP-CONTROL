<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Notifications\InvoiceExportMailNotification;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Servicio central del módulo de exportación de facturas vendidas:
 * - Archivo comprimido (.zip) con PDFs individuales + libro Excel (.xlsx) + índices CSV
 * - PDF consolidado (.pdf) con todas las facturas seleccionadas en un solo documento
 * - Libro Microsoft Excel (.xlsx) con hojas Facturas, Resumen y Detalle de ítems
 */
class InvoiceExportService
{
    public const MAX_CONSOLIDATED_PDF_INVOICES = 200;

    public const MAX_EMAIL_ATTACHMENT_BYTES = 12 * 1024 * 1024; // 12 MB crudos (~16 MB Base64 MIME seguro para Gmail/Hostinger)

    public const EMAIL_PACKAGES = [
        'zip_excel' => 'ZIP comprimido (PDFs) + Libro Excel (.xlsx)',
        'pdf_excel' => 'PDF consolidado (todas juntas) + Libro Excel (.xlsx)',
        'all' => 'Paquete completo (ZIP + PDF consolidado + Libro Excel .xlsx)',
        'excel' => 'Solo Libro Excel (.xlsx)',
    ];

    public const SALES_DOCUMENT_TYPES = [
        'E31', 'E32', 'E44', 'E45', 'E46',
        'B01', 'B02', 'B14', 'B15',
    ];

    public const ELECTRONIC_SALES_TYPES = [
        'E31', 'E32', 'E44', 'E45', 'E46',
    ];

    public const ELECTRONIC_ALL_TYPES = [
        'E31', 'E32', 'E33', 'E34', 'E41', 'E43', 'E44', 'E45', 'E46', 'E47',
    ];

    public const SERIE_B_TYPES = [
        'B01', 'B02', 'B04', 'B14', 'B15',
    ];

    public const SCOPE_LABELS = [
        'electronic_sales' => 'Solo Electrónicas e-CF (Serie E · Ventas)',
        'electronic_all' => 'Todos los e-CF (Serie E incl. Notas E33/E34)',
        'sales' => 'Ventas Serie E + Serie B (incl. contingencia)',
        'serie_b' => 'Solo Serie B (Tradicional / Pruebas / Contingencia)',
        'all' => 'Todos los comprobantes (Serie E + Serie B + Admin)',
    ];

    public const ECF_ENV_LABELS = [
        'production' => 'Solo Producción DGII (eCF)',
        'production_accepted' => 'Solo Producción DGII Aceptadas',
        'no_test' => 'Excluir pruebas (TesteCF / CerteCF)',
        'all' => 'Todos los ambientes (incl. pruebas y locales)',
    ];

    public const PAYMENT_METHOD_LABELS = [
        'cash' => 'EFECTIVO',
        'card' => 'TARJETA',
        'transfer' => 'TRANSFERENCIA',
        'bonogas' => 'BONOGAS',
        'cheque' => 'CHEQUE',
        'credit' => 'CRÉDITO',
    ];

    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly FiscalBackupService $fiscalBackupService,
    ) {}

    /**
     * Determina si la empresa opera como emisor electrónico en producción DGII (eCF).
     */
    public function companyUsesProductionEcf(Company $company): bool
    {
        if ($company->isElectronicIssuerInProduction()) {
            return true;
        }

        return $company->ecfDocuments()
            ->whereRaw("LOWER(environment) = 'ecf'")
            ->exists();
    }

    /**
     * Normaliza los filtros recibidos por consulta o formulario.
     * Si la empresa opera en producción DGII (eCF), el filtro por defecto muestra
     * únicamente comprobantes electrónicos Serie E de producción (excluyendo Serie B y pruebas).
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *   date_from: string,
     *   date_to: string,
     *   from_carbon: Carbon,
     *   to_carbon: Carbon,
     *   scope: string,
     *   ecf_env: string,
     *   document_type: ?string,
     *   status: ?string,
     *   payment_method: ?string,
     *   station_id: ?int,
     *   search: ?string,
     *   invoice_ids: array<int, int>
     * }
     */
    public function normalizeFilters(array $input, ?Company $company = null): array
    {
        $hasFrom = filled($input['date_from'] ?? null);
        $hasTo = filled($input['date_to'] ?? null);

        if ($hasFrom || $hasTo) {
            $from = Carbon::parse((string) ($hasFrom ? $input['date_from'] : $input['date_to']))->startOfDay();
            $to = Carbon::parse((string) ($hasTo ? $input['date_to'] : $input['date_from']))->endOfDay();
        } else {
            $from = now()->startOfMonth()->startOfDay();
            $to = now()->endOfMonth()->endOfDay();
        }

        $isProdEcf = $company !== null && $this->companyUsesProductionEcf($company);
        $defaultScope = $isProdEcf ? 'electronic_sales' : 'sales';
        $defaultEcfEnv = $isProdEcf ? 'production' : 'all';

        $requestedScope = filled($input['scope'] ?? null) ? trim((string) $input['scope']) : $defaultScope;
        $scope = array_key_exists($requestedScope, self::SCOPE_LABELS) ? $requestedScope : $defaultScope;

        $requestedEnv = filled($input['ecf_env'] ?? null) ? trim((string) $input['ecf_env']) : $defaultEcfEnv;
        $ecfEnv = array_key_exists($requestedEnv, self::ECF_ENV_LABELS) ? $requestedEnv : $defaultEcfEnv;

        // Si el usuario eligió explícitamente solo Serie B, no restringir por tabla ecf_documents (Serie B es local/contingencia)
        if ($scope === 'serie_b' && in_array($ecfEnv, ['production', 'production_accepted'], true)) {
            $ecfEnv = 'all';
        }

        $documentType = filled($input['document_type'] ?? null) ? strtoupper(trim((string) $input['document_type'])) : null;
        if ($documentType !== null && str_starts_with($documentType, 'B') && in_array($ecfEnv, ['production', 'production_accepted'], true)) {
            $ecfEnv = 'all';
        }
        $status = filled($input['status'] ?? null) ? trim((string) $input['status']) : null;
        if (! in_array($status, ['issued', 'voided'], true)) {
            $status = null;
        }
        $paymentMethod = filled($input['payment_method'] ?? null) ? strtolower(trim((string) $input['payment_method'])) : null;
        if (! array_key_exists((string) $paymentMethod, self::PAYMENT_METHOD_LABELS)) {
            $paymentMethod = null;
        }

        $stationId = filled($input['station_id'] ?? null) ? (int) $input['station_id'] : null;
        if ($stationId !== null && $stationId <= 0) {
            $stationId = null;
        }

        $search = filled($input['search'] ?? null) ? trim((string) $input['search']) : null;

        $rawIds = $input['invoice_ids'] ?? [];
        if (is_string($rawIds)) {
            $rawIds = array_filter(explode(',', $rawIds), static fn (string $v): bool => trim($v) !== '');
        }
        $invoiceIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, is_array($rawIds) ? $rawIds : []),
            static fn (int $id): bool => $id > 0
        )));

        return [
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'from_carbon' => $from,
            'to_carbon' => $to,
            'scope' => $scope,
            'ecf_env' => $ecfEnv,
            'document_type' => $documentType,
            'status' => $status,
            'payment_method' => $paymentMethod,
            'station_id' => $stationId,
            'search' => $search,
            'invoice_ids' => $invoiceIds,
        ];
    }

    /**
     * Construye la consulta Eloquent estrictamente aislada por empresa.
     * Si hay `invoice_ids` explícitos, se seleccionan únicamente esas facturas de la empresa.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Invoice>
     */
    public function buildQuery(Company $company, array $filters, bool $applyExplicitIds = true): Builder
    {
        $query = Invoice::query()->where('invoices.company_id', $company->id);

        if ($applyExplicitIds && ! empty($filters['invoice_ids'])) {
            return $query->whereIn('invoices.id', $filters['invoice_ids']);
        }

        $query->whereBetween('invoices.issued_at', [$filters['from_carbon'], $filters['to_carbon']]);

        $scope = (string) ($filters['scope'] ?? 'sales');
        match ($scope) {
            'electronic_sales' => $query->whereIn('invoices.document_type', self::ELECTRONIC_SALES_TYPES),
            'electronic_all' => $query->whereIn('invoices.document_type', self::ELECTRONIC_ALL_TYPES),
            'serie_b' => $query->whereIn('invoices.document_type', self::SERIE_B_TYPES),
            'sales' => $query->where(static function (Builder $q): void {
                $q->whereIn('invoices.document_type', self::SALES_DOCUMENT_TYPES)
                    ->orWhereHas('sale');
            }),
            default => null,
        };

        $ecfEnv = (string) ($filters['ecf_env'] ?? 'all');
        if ($ecfEnv === 'production') {
            $query->whereHas('ecfDocument', static function (Builder $eq): void {
                $eq->whereRaw("LOWER(environment) = 'ecf'");
            });
        } elseif ($ecfEnv === 'production_accepted') {
            $query->whereHas('ecfDocument', static function (Builder $eq): void {
                $eq->whereRaw("LOWER(environment) = 'ecf'")
                    ->whereIn('status', ['accepted', 'accepted_conditional']);
            });
        } elseif ($ecfEnv === 'no_test') {
            $query->whereDoesntHave('ecfDocument', static function (Builder $eq): void {
                $eq->whereRaw("LOWER(environment) IN ('testecf', 'certecf')");
            });
        }

        if (filled($filters['document_type'] ?? null)) {
            $query->where('invoices.document_type', $filters['document_type']);
        }

        if (filled($filters['status'] ?? null)) {
            $query->where('invoices.status', $filters['status']);
        }

        if (filled($filters['station_id'] ?? null)) {
            $query->where('invoices.station_id', (int) $filters['station_id']);
        }

        if (filled($filters['payment_method'] ?? null)) {
            $pm = (string) $filters['payment_method'];
            if ($pm === 'credit') {
                $query->where('invoices.payment_condition', 'credit');
            } elseif ($pm === 'cash') {
                $query->where(static function (Builder $q): void {
                    $q->whereNull('invoices.payment_condition')
                        ->orWhere('invoices.payment_condition', '!=', 'credit');
                })->where(static function (Builder $q): void {
                    $q->whereHas('sale', static fn (Builder $saleQ): Builder => $saleQ->where('payment_method', 'cash'))
                        ->orWhereDoesntHave('sale');
                });
            } else {
                $query->where(static function (Builder $q): void {
                    $q->whereNull('invoices.payment_condition')
                        ->orWhere('invoices.payment_condition', '!=', 'credit');
                })->whereHas('sale', static fn (Builder $sq): Builder => $sq->where('payment_method', $pm));
            }
        }

        if (filled($filters['search'] ?? null)) {
            $like = '%'.$filters['search'].'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('invoices.ncf', 'like', $like)
                    ->orWhere('invoices.customer_name', 'like', $like)
                    ->orWhere('invoices.customer_tax_id', 'like', $like)
                    ->orWhereHas('sale', static fn (Builder $sq): Builder => $sq->where('sale_number', 'like', $like));
            });
        }

        return $query;
    }

    /**
     * Calcula los indicadores del rango filtrado para mostrar tarjetas KPI y desglose por tipo.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   total_count: int,
     *   valid_count: int,
     *   voided_count: int,
     *   net_subtotal: float,
     *   net_tax: float,
     *   net_withholding_itbis: float,
     *   net_withholding_isr: float,
     *   net_total: float,
     *   net_gallons: float,
     *   by_type: array<string, array{type: string, label: string, count: int, valid_count: int, voided_count: int, gallons: float, subtotal: float, tax: float, total: float}>,
     *   by_payment: array<string, array{method: string, label: string, count: int, gallons: float, total: float}>,
     *   by_day: array<string, array{date: string, label: string, count: int, valid_count: int, voided_count: int, gallons: float, subtotal: float, tax: float, total: float}>
     * }
     */
    public function summarize(Company $company, array $filters, bool $applyExplicitIds = false): array
    {
        $totalCount = 0;
        $validCount = 0;
        $voidedCount = 0;
        $netSubtotal = 0.0;
        $netTax = 0.0;
        $netWithholdingItbis = 0.0;
        $netWithholdingIsr = 0.0;
        $netTotal = 0.0;
        $netGallons = 0.0;
        $byType = [];
        $byPayment = [];
        $byDay = [];

        $this->buildQuery($company, $filters, $applyExplicitIds)
            ->select([
                'invoices.id',
                'invoices.document_type',
                'invoices.issued_at',
                'invoices.status',
                'invoices.payment_condition',
                'invoices.subtotal',
                'invoices.tax',
                'invoices.withholding_itbis',
                'invoices.withholding_isr',
                'invoices.total',
            ])
            ->with(['sale:id,invoice_id,gallons,payment_method'])
            ->orderBy('invoices.id')
            ->chunkById(500, function (Collection $chunk) use (
                &$totalCount,
                &$validCount,
                &$voidedCount,
                &$netSubtotal,
                &$netTax,
                &$netWithholdingItbis,
                &$netWithholdingIsr,
                &$netTotal,
                &$netGallons,
                &$byType,
                &$byPayment,
                &$byDay
            ): void {
                foreach ($chunk as $invoice) {
                    /** @var Invoice $invoice */
                    $isVoided = $invoice->status === 'voided';
                    $docType = strtoupper(trim((string) ($invoice->document_type ?: 'OTR')));
                    $issuedAt = $invoice->issued_at ? Carbon::instance($invoice->issued_at) : now();
                    $dayKey = $issuedAt->format('Y-m-d');
                    $gallons = $this->resolveGallons($invoice);
                    $paymentKey = $this->resolvePaymentMethodKey($invoice);
                    $paymentLabel = self::PAYMENT_METHOD_LABELS[$paymentKey] ?? strtoupper($paymentKey);

                    $sub = (float) $invoice->subtotal;
                    $tax = (float) $invoice->tax;
                    $wItbis = (float) $invoice->withholding_itbis;
                    $wIsr = (float) $invoice->withholding_isr;
                    $tot = (float) $invoice->total;

                    if (! isset($byType[$docType])) {
                        $byType[$docType] = [
                            'type' => $docType,
                            'label' => $invoice->documentTypeLabel(),
                            'count' => 0,
                            'valid_count' => 0,
                            'voided_count' => 0,
                            'gallons' => 0.0,
                            'subtotal' => 0.0,
                            'tax' => 0.0,
                            'total' => 0.0,
                        ];
                    }

                    if (! isset($byDay[$dayKey])) {
                        $byDay[$dayKey] = [
                            'date' => $dayKey,
                            'label' => $issuedAt->format('d/m/Y'),
                            'count' => 0,
                            'valid_count' => 0,
                            'voided_count' => 0,
                            'gallons' => 0.0,
                            'subtotal' => 0.0,
                            'tax' => 0.0,
                            'total' => 0.0,
                        ];
                    }

                    $totalCount++;
                    $byType[$docType]['count']++;
                    $byDay[$dayKey]['count']++;

                    if ($isVoided) {
                        $voidedCount++;
                        $byType[$docType]['voided_count']++;
                        $byDay[$dayKey]['voided_count']++;
                    } else {
                        $validCount++;
                        $byType[$docType]['valid_count']++;
                        $byDay[$dayKey]['valid_count']++;

                        $netSubtotal += $sub;
                        $netTax += $tax;
                        $netWithholdingItbis += $wItbis;
                        $netWithholdingIsr += $wIsr;
                        $netTotal += $tot;
                        $netGallons += $gallons;

                        $byType[$docType]['gallons'] += $gallons;
                        $byType[$docType]['subtotal'] += $sub;
                        $byType[$docType]['tax'] += $tax;
                        $byType[$docType]['total'] += $tot;

                        $byDay[$dayKey]['gallons'] += $gallons;
                        $byDay[$dayKey]['subtotal'] += $sub;
                        $byDay[$dayKey]['tax'] += $tax;
                        $byDay[$dayKey]['total'] += $tot;

                        if (! isset($byPayment[$paymentKey])) {
                            $byPayment[$paymentKey] = [
                                'method' => $paymentKey,
                                'label' => $paymentLabel,
                                'count' => 0,
                                'gallons' => 0.0,
                                'total' => 0.0,
                            ];
                        }
                        $byPayment[$paymentKey]['count']++;
                        $byPayment[$paymentKey]['gallons'] += $gallons;
                        $byPayment[$paymentKey]['total'] += $tot;
                    }
                }
            });

        ksort($byType);
        ksort($byDay);
        uasort($byPayment, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return [
            'total_count' => $totalCount,
            'valid_count' => $validCount,
            'voided_count' => $voidedCount,
            'net_subtotal' => round($netSubtotal, 2),
            'net_tax' => round($netTax, 2),
            'net_withholding_itbis' => round($netWithholdingItbis, 2),
            'net_withholding_isr' => round($netWithholdingIsr, 2),
            'net_total' => round($netTotal, 2),
            'net_gallons' => round($netGallons, 4),
            'by_type' => $byType,
            'by_payment' => $byPayment,
            'by_day' => $byDay,
        ];
    }

    /**
     * Pre-renderiza PDFs individuales faltantes usando presupuesto de tiempo por lote (ej. 5.5 s)
     * para evitar timeouts HTTP en hosting compartido y volar sobre los PDFs ya cacheados.
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, completed: int, remaining: int, last_id: int, rendered_now: int, cache_hits: int, elapsed_ms: int, done: bool}
     */
    public function preparePdfChunk(
        Company $company,
        array $filters,
        int $afterId = 0,
        int $renderLimit = 35,
        float $maxSeconds = 5.5
    ): array {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $startedAt = microtime(true);
        $baseQuery = $this->buildQuery($company, $filters, true);
        $total = (clone $baseQuery)->count();

        if ($total === 0) {
            return [
                'total' => 0,
                'completed' => 0,
                'remaining' => 0,
                'last_id' => $afterId,
                'rendered_now' => 0,
                'cache_hits' => 0,
                'elapsed_ms' => 0,
                'done' => true,
            ];
        }

        $renderLimit = max(1, min(80, $renderLimit));
        $maxSeconds = max(1.5, min(15.0, $maxSeconds));
        $lastId = $afterId;
        $renderedNow = 0;
        $cacheHits = 0;
        $exhausted = false;

        while ($renderedNow < $renderLimit) {
            if ($renderedNow > 0 && (microtime(true) - $startedAt) >= $maxSeconds) {
                break;
            }

            // Consulta ultra-liviana: solo columnas necesarias para verificar caché en disco (sin cargar items ni XMLs)
            $window = (clone $baseQuery)
                ->select([
                    'invoices.id',
                    'invoices.company_id',
                    'invoices.invoice_template_id',
                    'invoices.ncf',
                    'invoices.status',
                    'invoices.total',
                    'invoices.customer_tax_id',
                    'invoices.voided_at',
                    'invoices.updated_at',
                ])
                ->with([
                    'ecfDocument:'.FiscalBackupService::PDF_CACHE_ECF_COLUMNS,
                    'template:id,updated_at',
                ])
                ->where('invoices.id', '>', $lastId)
                ->orderBy('invoices.id')
                ->limit(500)
                ->get();

            if ($window->isEmpty()) {
                $exhausted = true;
                break;
            }

            $batchCap = min(16, $renderLimit - $renderedNow);
            $missingIds = [];
            $tailHitId = $lastId;
            $windowCount = $window->count();

            foreach ($window as $candidate) {
                /** @var Invoice $candidate */
                if ($this->fiscalBackupService->isInvoicePdfCached($company, $candidate)) {
                    $cacheHits++;
                    $tailHitId = (int) $candidate->id;
                    if ($missingIds === []) {
                        $lastId = $tailHitId;
                    }

                    continue;
                }

                $missingIds[] = (int) $candidate->id;
                if (count($missingIds) >= $batchCap) {
                    break;
                }
            }

            if ($missingIds === []) {
                // Toda la ventana de 500 estaba en caché: avanzar rápido sin recargar nada
                if ($windowCount < 500) {
                    $exhausted = true;
                    break;
                }
                if ((microtime(true) - $startedAt) >= $maxSeconds) {
                    break;
                }

                continue;
            }

            // Cargar relaciones completas únicamente para los PDFs que faltan por renderizar (1 sola consulta)
            $toRender = Invoice::query()
                ->where('company_id', $company->id)
                ->whereIn('id', $missingIds)
                ->with([
                    'items',
                    'ecfDocument:'.FiscalBackupService::PDF_CACHE_ECF_COLUMNS,
                    'referencedInvoice:id,ncf,issued_at',
                    'fiscalAuthorization:id,valid_until',
                    'template:id,code,name,paper_size,show_qr,show_tax_breakdown,footer_text,primary_color,accent_color,updated_at',
                ])
                ->orderBy('id')
                ->get();

            $stoppedEarly = false;
            foreach ($toRender as $invoice) {
                if ($renderedNow > 0 && (microtime(true) - $startedAt) >= $maxSeconds) {
                    $stoppedEarly = true;
                    break;
                }

                $invoice->setRelation('company', $company);
                $res = $this->fiscalBackupService->ensureCachedInvoicePdf($company, $invoice);
                $lastId = (int) $invoice->id;
                if ($res['hit']) {
                    $cacheHits++;
                } else {
                    $renderedNow++;
                }

                if ($renderedNow >= $renderLimit) {
                    $stoppedEarly = true;
                    break;
                }
            }

            if (! $stoppedEarly) {
                // Todos los faltantes de la ventana fueron renderizados; incluir también los hits posteriores de la ventana
                if ($tailHitId > $lastId) {
                    $lastId = $tailHitId;
                }
                if ($windowCount < 500 && count($missingIds) < $batchCap) {
                    $exhausted = true;
                    break;
                }
            } else {
                break;
            }
        }

        $remaining = $exhausted ? 0 : (clone $baseQuery)->where('invoices.id', '>', $lastId)->count();
        $completed = max(0, $total - $remaining);

        return [
            'total' => $total,
            'completed' => $completed,
            'remaining' => $remaining,
            'last_id' => $lastId,
            'rendered_now' => $renderedNow,
            'cache_hits' => $cacheHits,
            'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'done' => $remaining === 0,
        ];
    }

    /**
     * Genera el archivo comprimido (.zip) con todos los PDFs individuales organizados por Mes/Tipo,
     * el libro Excel (.xlsx) completo y los índices CSV contables.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   file_name: string,
     *   relative_path: string,
     *   full_path: string,
     *   size_bytes: int,
     *   total_invoices: int,
     *   valid_invoices: int,
     *   voided_invoices: int,
     *   total_amount: float
     * }
     */
    public function buildZipArchive(
        Company $company,
        array $filters,
        ?string $existingExcelPath = null,
        ?array $precomputedSummary = null
    ): array {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $count = $this->buildQuery($company, $filters, true)->count();
        if ($count === 0) {
            throw ValidationException::withMessages([
                'export' => 'No se encontraron facturas con los filtros o la selección indicada.',
            ]);
        }

        [$fileName, $relativePath, $fullPath] = $this->allocateExportFile($company, $filters, 'zip');

        $rncDigits = preg_replace('/\D+/', '', (string) $company->tax_id) ?: ('company_'.$company->id);
        $periodSlug = $this->periodSlug($filters);

        $zip = new StreamingZipWriter($fullPath);

        $monthlySummary = [];
        $monthlyCsvRows = [];
        $usedEntryPaths = [];
        $totalInvoices = 0;
        $validInvoices = 0;
        $voidedInvoices = 0;
        $grandSubtotal = 0.0;
        $grandTax = 0.0;
        $grandTotal = 0.0;

        try {
            $this->buildQuery($company, $filters, true)
                ->with([
                    'sale:id,invoice_id,sale_number,gallons,unit_price,payment_method,payment_reference',
                    'ecfDocument:'.FiscalBackupService::PDF_CACHE_ECF_COLUMNS,
                    'template:id,code,name,paper_size,show_qr,show_tax_breakdown,footer_text,primary_color,accent_color,updated_at',
                ])
                ->orderBy('invoices.id')
                ->chunkById(400, function (Collection $invoices) use (
                    $company,
                    $zip,
                    $rncDigits,
                    &$monthlySummary,
                    &$monthlyCsvRows,
                    &$usedEntryPaths,
                    &$totalInvoices,
                    &$validInvoices,
                    &$voidedInvoices,
                    &$grandSubtotal,
                    &$grandTax,
                    &$grandTotal
                ): void {
                    foreach ($invoices as $invoice) {
                        /** @var Invoice $invoice */
                        $invoice->setRelation('company', $company);
                        $issuedAt = $invoice->issued_at ? Carbon::instance($invoice->issued_at) : now();
                        $monthKey = $issuedAt->format('Y-m');
                        $monthNumber = (int) $issuedAt->format('n');
                        $monthName = FiscalBackupService::MONTH_NAMES_ES[$monthNumber] ?? $issuedAt->format('m');
                        $monthFolder = "{$monthKey}_{$monthName}";

                        $docType = strtoupper(trim((string) ($invoice->document_type ?: 'OTR')));
                        $typeFolder = FiscalBackupService::TYPE_FOLDER_NAMES[$docType] ?? "{$docType}_Comprobantes";
                        $typeLabel = $invoice->documentTypeLabel();

                        $isVoided = $invoice->status === 'voided';
                        $safeNcf = preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $invoice->ncf) ?: ('INV'.$invoice->id);
                        $basePdfName = "RI_{$rncDigits}_{$safeNcf}_{$issuedAt->format('Y-m-d')}".($isVoided ? '_ANULADA' : '');
                        $entryPath = "{$monthFolder}/{$typeFolder}/{$basePdfName}.pdf";
                        if (isset($usedEntryPaths[$entryPath])) {
                            $entryPath = "{$monthFolder}/{$typeFolder}/{$basePdfName}_{$invoice->id}.pdf";
                        }
                        $usedEntryPaths[$entryPath] = true;

                        $pdfInfo = $this->fiscalBackupService->ensureCachedInvoicePdf($company, $invoice);
                        $zip->addStoredFile($entryPath, $pdfInfo['path'], $issuedAt->timestamp);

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
                            (string) ($invoice->sale?->sale_number ?: ''),
                            $issuedAt->format('Y-m-d H:i:s'),
                            (string) ($invoice->customer_name ?: 'Consumidor final'),
                            (string) ($invoice->customer_tax_id ?: ''),
                            $isVoided ? 'ANULADA' : 'EMITIDA',
                            $this->resolvePaymentMethodLabel($invoice),
                            number_format($this->resolveGallons($invoice), 4, '.', ''),
                            number_format($sub, 2, '.', ''),
                            number_format($tax, 2, '.', ''),
                            number_format($tot, 2, '.', ''),
                            (string) ($invoice->ecfDocument?->security_code ?: ''),
                            $entryPath,
                        ];
                    }
                });

            ksort($monthlySummary);

            foreach ($monthlySummary as $monthKey => $monthData) {
                $rows = $monthlyCsvRows[$monthKey] ?? [];
                usort($rows, static fn (array $a, array $b): int => strcmp((string) $a[3], (string) $b[3]) ?: strcmp((string) $a[0], (string) $b[0]));

                $zip->addDeflatedString(
                    "{$monthData['folder_name']}/INDICE_{$monthKey}.csv",
                    $this->encodeCsv(
                        ['NCF', 'TIPO', 'NO_VENTA', 'FECHA_EMISION', 'CLIENTE', 'RNC_CEDULA', 'ESTADO', 'METODO_PAGO', 'GALONES', 'SUBTOTAL_DOP', 'ITBIS_DOP', 'TOTAL_DOP', 'CODIGO_SEGURIDAD_DGII', 'ARCHIVO_PDF'],
                        $rows
                    )
                );
            }

            $summaryRows = [];
            foreach ($monthlySummary as $monthKey => $monthData) {
                ksort($monthData['by_type']);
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
                $this->periodLabel($filters),
                'TODOS',
                'Totales Netos (excluye anuladas)',
                $totalInvoices,
                $validInvoices,
                $voidedInvoices,
                number_format($grandSubtotal, 2, '.', ''),
                number_format($grandTax, 2, '.', ''),
                number_format($grandTotal, 2, '.', ''),
            ];

            $zip->addDeflatedString(
                'RESUMEN_CONTABLE_GENERAL.csv',
                $this->encodeCsv(
                    ['MES', 'MES_NOMBRE', 'TIPO_COMPROBANTE', 'DESCRIPCION_TIPO', 'CANTIDAD_TOTAL', 'CANTIDAD_VALIDAS', 'CANTIDAD_ANULADAS', 'SUBTOTAL_DOP', 'ITBIS_DOP', 'TOTAL_DOP'],
                    $summaryRows
                )
            );

            // Incluir el libro Excel (.xlsx) completo dentro del ZIP (reutilizándolo si ya fue generado)
            $excelEntryName = "Facturas_Vendidas_{$rncDigits}_{$periodSlug}.xlsx";
            if ($existingExcelPath !== null && is_file($existingExcelPath)) {
                $zip->addStoredFile($excelEntryName, $existingExcelPath);
            } else {
                $excelWriter = $this->populateExcelWorkbook($company, $filters, $precomputedSummary);
                $zip->addStoredString($excelEntryName, $excelWriter->toBinaryString());
            }

            $zip->close();
        } catch (\Throwable $e) {
            $zip->abort();
            throw $e;
        }

        return [
            'file_name' => $fileName,
            'relative_path' => $relativePath,
            'full_path' => $fullPath,
            'size_bytes' => file_exists($fullPath) ? (int) filesize($fullPath) : 0,
            'total_invoices' => $totalInvoices,
            'valid_invoices' => $validInvoices,
            'voided_invoices' => $voidedInvoices,
            'total_amount' => round($grandTotal, 2),
        ];
    }

    /**
     * Genera un único documento PDF consolidado con todas las facturas seleccionadas (1 factura por página)
     * más una portada ejecutiva opcional con el resumen del período.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   file_name: string,
     *   relative_path: string,
     *   full_path: string,
     *   size_bytes: int,
     *   total_invoices: int,
     *   valid_invoices: int,
     *   voided_invoices: int,
     *   total_amount: float
     * }
     */
    public function buildConsolidatedPdf(
        Company $company,
        array $filters,
        bool $includeSummaryCover = true
    ): array {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $query = $this->buildQuery($company, $filters, true);
        $count = (clone $query)->count();

        if ($count === 0) {
            throw ValidationException::withMessages([
                'export' => 'No se encontraron facturas con los filtros o la selección indicada.',
            ]);
        }

        $maxAllowed = max(10, (int) config('app.invoice_export_pdf_max', self::MAX_CONSOLIDATED_PDF_INVOICES));
        if ($count > $maxAllowed) {
            throw ValidationException::withMessages([
                'export' => "El rango seleccionado contiene {$count} facturas. Para generar un único PDF consolidado rápido sin exceder memoria, el máximo permitido es {$maxAllowed} facturas por archivo. Reduzca el rango de fechas, filtre por tipo de comprobante, o utilice el Archivo Comprimido (ZIP) que admite cualquier volumen.",
            ]);
        }

        $invoices = $query
            ->with([
                'company',
                'station:id,name',
                'sale:id,invoice_id,sale_number,gallons,unit_price,payment_method,payment_reference',
                'items',
                'ecfDocument:id,invoice_id,environment,status,mseller_status,security_code,internal_track_id,dgii_track_id,signed_date,sent_at,qr_url,updated_at',
                'referencedInvoice:id,ncf,issued_at',
                'fiscalAuthorization:id,valid_until',
                'template',
                'issuer:id,name',
            ])
            ->orderBy('invoices.issued_at')
            ->orderBy('invoices.id')
            ->get();

        $summary = $this->summarize($company, $filters, true);

        $preparedInvoices = [];
        foreach ($invoices as $invoice) {
            $ecfDoc = $invoice->ecfDocument;
            $templateSettings = $this->invoiceService->templateSettings($invoice);
            $qrDataUri = null;
            if ($templateSettings['show_qr'] ?? true) {
                $qrUrl = $ecfDoc?->qr_url ?: $this->invoiceService->officialQrUrl($invoice);
                $qrDataUri = $this->invoiceService->qrDataUriCompact($qrUrl);
            }

            $preparedInvoices[] = [
                'invoice' => $invoice,
                'ecfDoc' => $ecfDoc,
                'qrDataUri' => $qrDataUri,
                'templateSettings' => $templateSettings,
                'expirationDate' => $this->invoiceService->formattedFiscalExpirationDate($invoice),
                'documentLabel' => $this->invoiceService->documentLabel($invoice),
                'ncfPrefix' => $this->invoiceService->ncfPrefix($invoice),
                'paymentLabel' => $this->resolvePaymentMethodLabel($invoice),
                'gallons' => $this->resolveGallons($invoice),
            ];
        }

        $html = view('invoices.consolidated_pdf', [
            'company' => $company,
            'preparedInvoices' => $preparedInvoices,
            'summary' => $summary,
            'filters' => $filters,
            'periodLabel' => $this->periodLabel($filters),
            'activeFiltersLabel' => $this->activeFiltersDescription($filters),
            'includeSummaryCover' => $includeSummaryCover,
            'generatedAt' => now(),
        ])->render();

        $tempDir = storage_path('app/dompdf');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $options->set('tempDir', $tempDir);
        $options->set('fontDir', $tempDir);
        $options->set('fontCache', $tempDir);

        try {
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('letter', 'portrait');
            $dompdf->render();
            $pdfBytes = $dompdf->output();
        } finally {
            if (class_exists(\Dompdf\Image\Cache::class)) {
                \Dompdf\Image\Cache::clear();
            }
        }

        [$fileName, $relativePath, $fullPath] = $this->allocateExportFile($company, $filters, 'pdf');
        if (@file_put_contents($fullPath, $pdfBytes, LOCK_EX) === false) {
            throw new RuntimeException("No se pudo guardar el PDF consolidado en {$fullPath}.");
        }

        return [
            'file_name' => $fileName,
            'relative_path' => $relativePath,
            'full_path' => $fullPath,
            'size_bytes' => file_exists($fullPath) ? (int) filesize($fullPath) : 0,
            'total_invoices' => $summary['total_count'],
            'valid_invoices' => $summary['valid_count'],
            'voided_invoices' => $summary['voided_count'],
            'total_amount' => $summary['net_total'],
        ];
    }

    /**
     * Genera el libro Excel (.xlsx) con 3 hojas formateadas (Facturas, Resumen, Detalle_Items).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   file_name: string,
     *   relative_path: string,
     *   full_path: string,
     *   size_bytes: int,
     *   total_invoices: int,
     *   valid_invoices: int,
     *   voided_invoices: int,
     *   total_amount: float
     * }
     */
    public function buildExcelWorkbook(
        Company $company,
        array $filters,
        ?array $precomputedSummary = null
    ): array {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $count = $precomputedSummary !== null
            ? (int) ($precomputedSummary['total_count'] ?? 0)
            : $this->buildQuery($company, $filters, true)->count();
        if ($count === 0) {
            throw ValidationException::withMessages([
                'export' => 'No se encontraron facturas con los filtros o la selección indicada.',
            ]);
        }

        $summary = $precomputedSummary ?? $this->summarize($company, $filters, true);
        $writer = $this->populateExcelWorkbook($company, $filters, $summary);

        [$fileName, $relativePath, $fullPath] = $this->allocateExportFile($company, $filters, 'xlsx');
        $writer->saveToFile($fullPath);

        return [
            'file_name' => $fileName,
            'relative_path' => $relativePath,
            'full_path' => $fullPath,
            'size_bytes' => file_exists($fullPath) ? (int) filesize($fullPath) : 0,
            'total_invoices' => $summary['total_count'],
            'valid_invoices' => $summary['valid_count'],
            'voided_invoices' => $summary['voided_count'],
            'total_amount' => $summary['net_total'],
        ];
    }

    /**
     * Valida y resuelve una lista de correos destinatarios (acepta varios separados por coma o punto y coma).
     *
     * @return array<int, string>
     */
    public function parseRecipients(Company $company, ?string $rawInput): array
    {
        $raw = trim((string) ($rawInput ?? ''));
        if ($raw !== '') {
            $tokens = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $valid = [];
            $seen = [];
            $invalid = [];

            foreach ($tokens as $token) {
                $email = trim($token);
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $invalid[] = $email;

                    continue;
                }
                $lower = mb_strtolower($email, 'UTF-8');
                if (! isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $valid[] = $email;
                }
            }

            if ($invalid !== []) {
                throw ValidationException::withMessages([
                    'recipient_email' => 'Correo(s) electrónico(s) inválido(s): '.implode(', ', $invalid),
                ]);
            }

            if (count($valid) > 5) {
                throw ValidationException::withMessages([
                    'recipient_email' => 'Puede enviar el paquete hasta a un máximo de 5 correos por operación.',
                ]);
            }

            return $valid;
        }

        $savedRecipients = $company->monthlyInvoiceRecipients()
            ->where('active', true)
            ->orderBy('id')
            ->pluck('email')
            ->filter(static fn (mixed $e): bool => filter_var(trim((string) $e), FILTER_VALIDATE_EMAIL) !== false)
            ->values()
            ->all();

        if ($savedRecipients !== []) {
            return array_slice($savedRecipients, 0, 5);
        }

        $fallback = $this->fiscalBackupService->resolveBackupRecipients($company);
        if ($fallback === []) {
            throw ValidationException::withMessages([
                'recipient_email' => 'Indique al menos un correo electrónico de destino (por ejemplo el correo de su contable).',
            ]);
        }

        return array_slice($fallback, 0, 5);
    }

    /**
     * Genera los archivos solicitados (ZIP, Excel y/o PDF consolidado) y los envía por correo electrónico
     * al contable / destinatarios indicados. Adjunta directo hasta 15 MB y genera enlace firmado (7 días)
     * para cualquier archivo que supere el límite SMTP.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   ok: bool,
     *   recipients: array<int, string>,
     *   package: string,
     *   delivery_mode: string,
     *   total_invoices: int,
     *   valid_invoices: int,
     *   voided_invoices: int,
     *   total_amount: float,
     *   files: array<int, array{format: string, label: string, file_name: string, size_bytes: int, attached: bool, signed_url: string}>,
     *   message: string
     * }
     */
    public function resolvedMaxAttachmentBytes(?int $override = null): int
    {
        if ($override !== null) {
            return max(1, $override);
        }

        $configuredMb = (int) config('mail.invoice_export_max_attachment_mb', 12);
        $safeMb = max(2, min(20, $configuredMb));

        return $safeMb * 1024 * 1024;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{excel?: ?string, zip?: ?string, pdf?: ?string}|null  $prebuiltFiles
     */
    public function sendByEmail(
        Company $company,
        array $filters,
        string $package = 'zip_excel',
        ?string $rawRecipients = null,
        bool $includeSummaryCover = true,
        ?string $senderNote = null,
        ?string $requestedByName = null,
        ?int $maxAttachmentBytes = null,
        ?array $prebuiltFiles = null,
        int $signedLinkDays = 7,
        int $pauseSecondsBetweenRecipients = 0
    ): array {
        if (! array_key_exists($package, self::EMAIL_PACKAGES)) {
            $package = 'zip_excel';
        }

        $recipients = $this->parseRecipients($company, $rawRecipients);

        $count = $this->buildQuery($company, $filters, true)->count();
        if ($count === 0) {
            throw ValidationException::withMessages([
                'export' => 'No se encontraron facturas con los filtros o la selección indicada.',
            ]);
        }

        $summary = $this->summarize($company, $filters, true);
        $rawArtifacts = [];

        // Excel siempre va primero para priorizar adjuntarlo directamente por su bajo peso
        $prebuiltExcelName = is_string($prebuiltFiles['excel'] ?? null) ? basename(trim($prebuiltFiles['excel'])) : '';
        $prebuiltExcelPath = $prebuiltExcelName !== '' && str_ends_with(strtolower($prebuiltExcelName), '.xlsx')
            ? $this->resolveStoredExportPath($company->id, $prebuiltExcelName)
            : null;

        if ($prebuiltExcelPath !== null) {
            $excelPathForZip = $prebuiltExcelPath;
            $rawArtifacts[] = [
                'format' => 'excel',
                'label' => 'Libro Excel (.xlsx)',
                'file_name' => basename($prebuiltExcelPath),
                'full_path' => $prebuiltExcelPath,
                'mime' => $this->contentTypeForFileName($prebuiltExcelPath),
                'size_bytes' => (int) filesize($prebuiltExcelPath),
            ];
        } else {
            $excelResult = $this->buildExcelWorkbook($company, $filters, $summary);
            $excelPathForZip = $excelResult['full_path'];
            $rawArtifacts[] = [
                'format' => 'excel',
                'label' => 'Libro Excel (.xlsx)',
                'file_name' => $excelResult['file_name'],
                'full_path' => $excelResult['full_path'],
                'mime' => $this->contentTypeForFileName($excelResult['file_name']),
                'size_bytes' => $excelResult['size_bytes'],
            ];
        }

        if (in_array($package, ['pdf_excel', 'all'], true)) {
            $prebuiltPdfName = is_string($prebuiltFiles['pdf'] ?? null) ? basename(trim($prebuiltFiles['pdf'])) : '';
            $prebuiltPdfPath = $prebuiltPdfName !== '' && str_ends_with(strtolower($prebuiltPdfName), '.pdf')
                ? $this->resolveStoredExportPath($company->id, $prebuiltPdfName)
                : null;

            if ($prebuiltPdfPath !== null) {
                $rawArtifacts[] = [
                    'format' => 'pdf',
                    'label' => 'PDF Consolidado',
                    'file_name' => basename($prebuiltPdfPath),
                    'full_path' => $prebuiltPdfPath,
                    'mime' => $this->contentTypeForFileName($prebuiltPdfPath),
                    'size_bytes' => (int) filesize($prebuiltPdfPath),
                ];
            } else {
                $pdfResult = $this->buildConsolidatedPdf($company, $filters, $includeSummaryCover);
                $rawArtifacts[] = [
                    'format' => 'pdf',
                    'label' => 'PDF Consolidado',
                    'file_name' => $pdfResult['file_name'],
                    'full_path' => $pdfResult['full_path'],
                    'mime' => $this->contentTypeForFileName($pdfResult['file_name']),
                    'size_bytes' => $pdfResult['size_bytes'],
                ];
            }
        }

        if (in_array($package, ['zip_excel', 'all'], true)) {
            $prebuiltZipName = is_string($prebuiltFiles['zip'] ?? null) ? basename(trim($prebuiltFiles['zip'])) : '';
            $prebuiltZipPath = $prebuiltZipName !== '' && str_ends_with(strtolower($prebuiltZipName), '.zip')
                ? $this->resolveStoredExportPath($company->id, $prebuiltZipName)
                : null;

            if ($prebuiltZipPath !== null) {
                $rawArtifacts[] = [
                    'format' => 'zip',
                    'label' => 'Archivo Comprimido (ZIP)',
                    'file_name' => basename($prebuiltZipPath),
                    'full_path' => $prebuiltZipPath,
                    'mime' => $this->contentTypeForFileName($prebuiltZipPath),
                    'size_bytes' => (int) filesize($prebuiltZipPath),
                ];
            } else {
                $zipResult = $this->buildZipArchive($company, $filters, $excelPathForZip, $summary);
                $rawArtifacts[] = [
                    'format' => 'zip',
                    'label' => 'Archivo Comprimido (ZIP)',
                    'file_name' => $zipResult['file_name'],
                    'full_path' => $zipResult['full_path'],
                    'mime' => $this->contentTypeForFileName($zipResult['file_name']),
                    'size_bytes' => $zipResult['size_bytes'],
                ];
            }
        }

        $budget = $this->resolvedMaxAttachmentBytes($maxAttachmentBytes);
        $signedLinkDays = max(1, min(30, $signedLinkDays));
        $usedAttachmentBytes = 0;
        $artifacts = [];
        $attachedCount = 0;
        $linkedCount = 0;

        foreach ($rawArtifacts as $item) {
            $signedUrl = URL::temporarySignedRoute(
                'invoice-exports.public-download',
                now()->addDays($signedLinkDays),
                ['company' => $company->id, 'file' => $item['file_name']]
            );

            $canAttach = $item['size_bytes'] > 0 && ($usedAttachmentBytes + $item['size_bytes']) <= $budget;
            if ($canAttach) {
                $usedAttachmentBytes += $item['size_bytes'];
                $attachedCount++;
            } else {
                $linkedCount++;
            }

            $artifacts[] = [
                ...$item,
                'attached' => $canAttach,
                'signed_url' => $signedUrl,
            ];
        }

        $deliveryMode = match (true) {
            $linkedCount === 0 => 'attachment',
            $attachedCount === 0 => 'signed_link',
            default => 'hybrid',
        };

        $notification = new InvoiceExportMailNotification(
            company: $company,
            periodLabel: $this->periodLabel($filters),
            filtersLabel: $this->activeFiltersDescription($filters),
            summary: $summary,
            artifacts: $artifacts,
            senderNote: filled($senderNote) ? trim((string) $senderNote) : null,
            requestedByName: $requestedByName,
            signedLinkDays: $signedLinkDays,
        );

        $deliveredRecipients = [];
        $failedRecipients = [];
        $errorMessages = [];

        foreach ($recipients as $index => $recipient) {
            if ($index > 0 && $pauseSecondsBetweenRecipients > 0) {
                sleep($pauseSecondsBetweenRecipients);
            }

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
                $failedRecipients[] = $recipient;
                $errorMessages[] = "{$recipient}: {$lastError->getMessage()}";
                Log::warning('Error enviando exportación de facturas por correo SMTP.', [
                    'company_id' => $company->id,
                    'recipient' => $recipient,
                    'package' => $package,
                    'error' => $lastError->getMessage(),
                ]);
            } else {
                $deliveredRecipients[] = $recipient;
            }
        }

        $serializedFiles = array_map(static fn (array $a): array => [
            'format' => $a['format'],
            'label' => $a['label'],
            'file_name' => $a['file_name'],
            'size_bytes' => $a['size_bytes'],
            'attached' => $a['attached'],
            'signed_url' => $a['signed_url'],
        ], $artifacts);

        if ($failedRecipients !== []) {
            return [
                'ok' => false,
                'recipients' => $recipients,
                'delivered_recipients' => $deliveredRecipients,
                'failed_recipients' => $failedRecipients,
                'package' => $package,
                'delivery_mode' => $deliveryMode,
                'total_invoices' => $summary['total_count'],
                'valid_invoices' => $summary['valid_count'],
                'voided_invoices' => $summary['voided_count'],
                'total_amount' => $summary['net_total'],
                'files' => $serializedFiles,
                'message' => 'No se pudo enviar el correo por SMTP: '.implode(' | ', $errorMessages),
            ];
        }

        $modeDescription = match ($deliveryMode) {
            'attachment' => 'archivos adjuntos directos',
            'signed_link' => "enlaces seguros válidos {$signedLinkDays} días",
            default => "adjuntos directos + enlace seguro {$signedLinkDays} días",
        };

        return [
            'ok' => true,
            'recipients' => $recipients,
            'delivered_recipients' => $deliveredRecipients,
            'failed_recipients' => [],
            'package' => $package,
            'delivery_mode' => $deliveryMode,
            'total_invoices' => $summary['total_count'],
            'valid_invoices' => $summary['valid_count'],
            'voided_invoices' => $summary['voided_count'],
            'total_amount' => $summary['net_total'],
            'files' => $serializedFiles,
            'message' => sprintf(
                'Correo enviado (%d factura%s · %s · %s) a: %s.',
                $summary['total_count'],
                $summary['total_count'] === 1 ? '' : 's',
                self::EMAIL_PACKAGES[$package],
                $modeDescription,
                implode(', ', $recipients)
            ),
        ];
    }

    public function resolveStoredExportPath(int $companyId, string $fileName): ?string
    {
        $clean = basename(trim($fileName));
        if (! preg_match('/^facturas-vendidas-[A-Za-z0-9._-]+\.(zip|pdf|xlsx)$/i', $clean)) {
            return null;
        }

        $relativePath = "invoice-exports/company_{$companyId}/{$clean}";
        if (! Storage::disk('local')->exists($relativePath)) {
            return null;
        }

        return Storage::disk('local')->path($relativePath);
    }

    public function contentTypeForFileName(string $fileName): string
    {
        return match (strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
            'zip' => 'application/zip',
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>|null  $precomputedSummary
     */
    private function populateExcelWorkbook(
        Company $company,
        array $filters,
        ?array $precomputedSummary = null
    ): XlsxWorkbookWriter {
        $summary = $precomputedSummary ?? $this->summarize($company, $filters, true);
        $periodLabel = $this->periodLabel($filters);
        $filtersLabel = $this->activeFiltersDescription($filters);

        $writer = new XlsxWorkbookWriter;

        // ============================================================
        // HOJA 1: FACTURAS (Detalle completo)
        // ============================================================
        $invoiceRows = [];
        $invoiceRows[] = [['value' => strtoupper((string) $company->legal_name).' — REPORTE DE FACTURAS VENDIDAS', 'style' => XlsxWorkbookWriter::STYLE_TITLE]];
        $invoiceRows[] = [['value' => 'RNC: '.($company->tax_id ?: 'No registrado').'  |  Período: '.$periodLabel.'  |  Generado: '.now()->format('d/m/Y H:i').'  |  '.$filtersLabel, 'style' => XlsxWorkbookWriter::STYLE_SUBTITLE]];
        $invoiceRows[] = []; // Fila separadora

        $headers = [
            '#',
            'Fecha Emisión',
            'NCF / e-NCF',
            'Tipo',
            'Descripción Comprobante',
            'No. Venta',
            'Estación',
            'Cliente / Razón Social',
            'RNC / Cédula',
            'Condición',
            'Método Pago',
            'Ref. Pago',
            'Galones',
            'Precio/Galón',
            'Subtotal (RD$)',
            'ITBIS (RD$)',
            'ITBIS Ret. (RD$)',
            'ISR Ret. (RD$)',
            'Total (RD$)',
            'Estado',
            'Estado DGII',
            'Cód. Seguridad',
            'Track ID DGII',
            'Emitida Por',
        ];
        $invoiceRows[] = array_map(
            static fn (string $label): array => ['value' => $label, 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            $headers
        );

        $itemRows = [];
        $itemRows[] = [['value' => strtoupper((string) $company->legal_name).' — DETALLE DE ÍTEMS FACTURADOS', 'style' => XlsxWorkbookWriter::STYLE_TITLE]];
        $itemRows[] = [['value' => 'Período: '.$periodLabel.'  |  Generado: '.now()->format('d/m/Y H:i'), 'style' => XlsxWorkbookWriter::STYLE_SUBTITLE]];
        $itemRows[] = [];
        $itemHeaders = [
            'Fecha Emisión',
            'NCF / e-NCF',
            'Tipo',
            'No. Venta',
            'Cliente',
            'Estado Factura',
            'Descripción Ítem',
            'Cantidad',
            'Precio Unitario (RD$)',
            'ITBIS (%)',
            'Total Línea (RD$)',
        ];
        $itemRows[] = array_map(
            static fn (string $label): array => ['value' => $label, 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            $itemHeaders
        );

        $rowNum = 0;
        $itemRowNum = 0;
        $netItemQty = 0.0;
        $netItemTotal = 0.0;

        $this->buildQuery($company, $filters, true)
            ->with([
                'station:id,name',
                'sale:id,invoice_id,sale_number,gallons,unit_price,payment_method,payment_reference',
                'items:id,invoice_id,description,quantity,unit_price,tax_rate,line_total',
                'ecfDocument:id,invoice_id,environment,status,mseller_status,security_code,internal_track_id,dgii_track_id',
                'issuer:id,name',
            ])
            ->orderBy('invoices.issued_at')
            ->orderBy('invoices.id')
            ->chunk(250, function (Collection $invoices) use (
                &$invoiceRows,
                &$itemRows,
                &$rowNum,
                &$itemRowNum,
                &$netItemQty,
                &$netItemTotal
            ): void {
                foreach ($invoices as $invoice) {
                    /** @var Invoice $invoice */
                    $rowNum++;
                    $isZebra = ($rowNum % 2) === 0;
                    $isVoided = $invoice->status === 'voided';
                    $textStyle = $isZebra ? XlsxWorkbookWriter::STYLE_ZEBRA : XlsxWorkbookWriter::STYLE_DEFAULT;
                    $centerStyle = $isZebra ? XlsxWorkbookWriter::STYLE_ZEBRA_CENTER : XlsxWorkbookWriter::STYLE_CENTER;
                    $currStyle = $isZebra ? XlsxWorkbookWriter::STYLE_ZEBRA_CURRENCY : XlsxWorkbookWriter::STYLE_CURRENCY;
                    $dec4Style = $isZebra ? XlsxWorkbookWriter::STYLE_ZEBRA_DECIMAL4 : XlsxWorkbookWriter::STYLE_DECIMAL4;
                    $statusStyle = $isVoided ? XlsxWorkbookWriter::STYLE_STATUS_VOID : XlsxWorkbookWriter::STYLE_STATUS_OK;

                    $issuedAt = $invoice->issued_at ? Carbon::instance($invoice->issued_at) : now();
                    $gallons = $this->resolveGallons($invoice);
                    $unitPrice = $invoice->sale ? (float) $invoice->sale->unit_price : (float) ($invoice->items->first()?->unit_price ?? 0);
                    $paymentLabel = $this->resolvePaymentMethodLabel($invoice);
                    $ecfStatus = $invoice->ecfDocument ? $invoice->ecfDocument->statusLabel() : 'Local';

                    $invoiceRows[] = [
                        ['value' => $rowNum, 'type' => 'n', 'style' => $centerStyle],
                        ['value' => $issuedAt->format('d/m/Y H:i'), 'style' => $centerStyle],
                        ['value' => (string) $invoice->ncf, 'style' => $centerStyle],
                        ['value' => strtoupper((string) $invoice->document_type), 'style' => $centerStyle],
                        ['value' => $invoice->documentTypeLabel(), 'style' => $textStyle],
                        ['value' => (string) ($invoice->sale?->sale_number ?: '—'), 'style' => $centerStyle],
                        ['value' => (string) ($invoice->station?->name ?: '—'), 'style' => $textStyle],
                        ['value' => (string) ($invoice->customer_name ?: 'Consumidor final'), 'style' => $textStyle],
                        ['value' => (string) ($invoice->customer_tax_id ?: ''), 'style' => $centerStyle],
                        ['value' => $invoice->payment_condition === 'credit' ? 'CRÉDITO' : 'CONTADO', 'style' => $centerStyle],
                        ['value' => $paymentLabel, 'style' => $centerStyle],
                        ['value' => (string) ($invoice->sale?->payment_reference ?: ''), 'style' => $textStyle],
                        ['value' => round($gallons, 4), 'type' => 'n', 'style' => $dec4Style],
                        ['value' => round($unitPrice, 2), 'type' => 'n', 'style' => $currStyle],
                        ['value' => round((float) $invoice->subtotal, 2), 'type' => 'n', 'style' => $currStyle],
                        ['value' => round((float) $invoice->tax, 2), 'type' => 'n', 'style' => $currStyle],
                        ['value' => round((float) $invoice->withholding_itbis, 2), 'type' => 'n', 'style' => $currStyle],
                        ['value' => round((float) $invoice->withholding_isr, 2), 'type' => 'n', 'style' => $currStyle],
                        ['value' => round((float) $invoice->total, 2), 'type' => 'n', 'style' => $currStyle],
                        ['value' => $isVoided ? 'ANULADA' : 'EMITIDA', 'style' => $statusStyle],
                        ['value' => $ecfStatus, 'style' => $centerStyle],
                        ['value' => (string) ($invoice->ecfDocument?->security_code ?: ''), 'style' => $centerStyle],
                        ['value' => (string) ($invoice->ecfDocument?->dgii_track_id ?: ($invoice->ecfDocument?->internal_track_id ?: '')), 'style' => $textStyle],
                        ['value' => (string) ($invoice->issuer?->name ?: 'Sistema'), 'style' => $textStyle],
                    ];

                    $items = $invoice->items->isNotEmpty() ? $invoice->items : collect([
                        (object) [
                            'description' => 'GLP Propano',
                            'quantity' => $gallons > 0 ? $gallons : 1.0,
                            'unit_price' => $unitPrice > 0 ? $unitPrice : (float) $invoice->total,
                            'tax_rate' => (float) $invoice->subtotal > 0 ? round(((float) $invoice->tax / (float) $invoice->subtotal) * 100, 2) : 0.0,
                            'line_total' => (float) $invoice->total,
                        ],
                    ]);

                    foreach ($items as $item) {
                        $itemRowNum++;
                        $iz = ($itemRowNum % 2) === 0;
                        $itText = $iz ? XlsxWorkbookWriter::STYLE_ZEBRA : XlsxWorkbookWriter::STYLE_DEFAULT;
                        $itCenter = $iz ? XlsxWorkbookWriter::STYLE_ZEBRA_CENTER : XlsxWorkbookWriter::STYLE_CENTER;
                        $itCurr = $iz ? XlsxWorkbookWriter::STYLE_ZEBRA_CURRENCY : XlsxWorkbookWriter::STYLE_CURRENCY;
                        $itDec4 = $iz ? XlsxWorkbookWriter::STYLE_ZEBRA_DECIMAL4 : XlsxWorkbookWriter::STYLE_DECIMAL4;

                        $qty = (float) $item->quantity;
                        $lineTotal = (float) $item->line_total;
                        if (! $isVoided) {
                            $netItemQty += $qty;
                            $netItemTotal += $lineTotal;
                        }

                        $itemRows[] = [
                            ['value' => $issuedAt->format('d/m/Y H:i'), 'style' => $itCenter],
                            ['value' => (string) $invoice->ncf, 'style' => $itCenter],
                            ['value' => strtoupper((string) $invoice->document_type), 'style' => $itCenter],
                            ['value' => (string) ($invoice->sale?->sale_number ?: '—'), 'style' => $itCenter],
                            ['value' => (string) ($invoice->customer_name ?: 'Consumidor final'), 'style' => $itText],
                            ['value' => $isVoided ? 'ANULADA' : 'EMITIDA', 'style' => $statusStyle],
                            ['value' => (string) $item->description, 'style' => $itText],
                            ['value' => round($qty, 4), 'type' => 'n', 'style' => $itDec4],
                            ['value' => round((float) $item->unit_price, 2), 'type' => 'n', 'style' => $itCurr],
                            ['value' => round((float) $item->tax_rate, 2), 'type' => 'n', 'style' => $itCenter],
                            ['value' => round($lineTotal, 2), 'type' => 'n', 'style' => $itCurr],
                        ];
                    }
                }
            });

        $lastInvoiceDataRow = count($invoiceRows);
        $invoiceRows[] = [
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => 'TOTALES NETOS (excluye anuladas)', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $summary['valid_count'].' vigentes', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $summary['voided_count'].' anuladas', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $summary['net_gallons'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_DECIMAL4],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $summary['net_subtotal'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => $summary['net_tax'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => $summary['net_withholding_itbis'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => $summary['net_withholding_isr'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => $summary['net_total'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => $summary['total_count'].' total', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
        ];

        $writer->addSheet(
            name: 'Facturas',
            rows: $invoiceRows,
            freezeRow: 4,
            autoFilter: ['row' => 4, 'from_col' => 0, 'to_col' => count($headers) - 1, 'to_row' => $lastInvoiceDataRow],
            colWidths: [
                0 => 7,
                1 => 18,
                2 => 18,
                3 => 8,
                4 => 32,
                5 => 16,
                6 => 20,
                7 => 28,
                8 => 16,
                9 => 12,
                10 => 15,
                11 => 18,
                12 => 14,
                13 => 15,
                14 => 17,
                15 => 15,
                16 => 16,
                17 => 16,
                18 => 18,
                19 => 13,
                20 => 18,
                21 => 15,
                22 => 26,
                23 => 20,
            ],
            merges: ['A1:X1', 'A2:X2']
        );

        // ============================================================
        // HOJA 2: RESUMEN EJECUTIVO Y CONTABLE
        // ============================================================
        $summarySheetRows = [];
        $summaryMerges = ['A1:H1', 'A2:H2'];
        $summarySheetRows[] = [['value' => strtoupper((string) $company->legal_name).' — RESUMEN CONTABLE DE FACTURAS', 'style' => XlsxWorkbookWriter::STYLE_TITLE]];
        $summarySheetRows[] = [['value' => 'RNC: '.($company->tax_id ?: 'No registrado').'  |  Período: '.$periodLabel.'  |  '.$filtersLabel, 'style' => XlsxWorkbookWriter::STYLE_SUBTITLE]];
        $summarySheetRows[] = [];

        $sec1Row = count($summarySheetRows) + 1;
        $summaryMerges[] = "A{$sec1Row}:H{$sec1Row}";
        $summarySheetRows[] = [['value' => '1. INDICADORES GENERALES DEL PERÍODO', 'style' => XlsxWorkbookWriter::STYLE_SECTION]];
        $summarySheetRows[] = [
            ['value' => 'Concepto', 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            ['value' => 'Valor', 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            ['value' => 'Observación', 'style' => XlsxWorkbookWriter::STYLE_HEADER],
        ];
        $summarySheetRows[] = [
            ['value' => 'Total de facturas seleccionadas', 'style' => XlsxWorkbookWriter::STYLE_DEFAULT],
            ['value' => $summary['total_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
            ['value' => $summary['valid_count'].' vigentes · '.$summary['voided_count'].' anuladas', 'style' => XlsxWorkbookWriter::STYLE_DEFAULT],
        ];
        $summarySheetRows[] = [
            ['value' => 'Galones netos despachados', 'style' => XlsxWorkbookWriter::STYLE_ZEBRA],
            ['value' => $summary['net_gallons'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_ZEBRA_DECIMAL4],
            ['value' => 'Excluye facturas anuladas', 'style' => XlsxWorkbookWriter::STYLE_ZEBRA],
        ];
        $summarySheetRows[] = [
            ['value' => 'Subtotal neto (RD$)', 'style' => XlsxWorkbookWriter::STYLE_DEFAULT],
            ['value' => $summary['net_subtotal'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
            ['value' => 'Base imponible / exenta neta', 'style' => XlsxWorkbookWriter::STYLE_DEFAULT],
        ];
        $summarySheetRows[] = [
            ['value' => 'ITBIS neto facturado (RD$)', 'style' => XlsxWorkbookWriter::STYLE_ZEBRA],
            ['value' => $summary['net_tax'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_ZEBRA_CURRENCY],
            ['value' => 'Impuesto facturado vigente', 'style' => XlsxWorkbookWriter::STYLE_ZEBRA],
        ];
        $summarySheetRows[] = [
            ['value' => 'Total neto vendido (RD$)', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $summary['net_total'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => 'Excluye comprobantes anulados', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
        ];
        $summarySheetRows[] = [];

        // Desglose por tipo de comprobante
        $sec2Row = count($summarySheetRows) + 1;
        $summaryMerges[] = "A{$sec2Row}:H{$sec2Row}";
        $summarySheetRows[] = [['value' => '2. DESGLOSE POR TIPO DE COMPROBANTE FISCAL', 'style' => XlsxWorkbookWriter::STYLE_SECTION]];
        $summarySheetRows[] = array_map(
            static fn (string $h): array => ['value' => $h, 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            ['Tipo', 'Descripción', 'Total Docs', 'Vigentes', 'Anuladas', 'Galones Netos', 'Subtotal (RD$)', 'Total Neto (RD$)']
        );
        foreach ($summary['by_type'] as $typeRow) {
            $summarySheetRows[] = [
                ['value' => $typeRow['type'], 'style' => XlsxWorkbookWriter::STYLE_CENTER],
                ['value' => $typeRow['label'], 'style' => XlsxWorkbookWriter::STYLE_DEFAULT],
                ['value' => $typeRow['count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => $typeRow['valid_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => $typeRow['voided_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => round($typeRow['gallons'], 4), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_DECIMAL4],
                ['value' => round($typeRow['subtotal'], 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
                ['value' => round($typeRow['total'], 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
            ];
        }
        $summarySheetRows[] = [
            ['value' => 'TOTAL', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => 'Totales netos del período', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $summary['total_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_INTEGER],
            ['value' => $summary['valid_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_INTEGER],
            ['value' => $summary['voided_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_INTEGER],
            ['value' => $summary['net_gallons'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_DECIMAL4],
            ['value' => $summary['net_subtotal'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
            ['value' => $summary['net_total'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
        ];
        $summarySheetRows[] = [];

        // Desglose por método de pago
        $sec3Row = count($summarySheetRows) + 1;
        $summaryMerges[] = "A{$sec3Row}:H{$sec3Row}";
        $summarySheetRows[] = [['value' => '3. DESGLOSE POR MÉTODO DE PAGO (SOLO VIGENTES)', 'style' => XlsxWorkbookWriter::STYLE_SECTION]];
        $summarySheetRows[] = array_map(
            static fn (string $h): array => ['value' => $h, 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            ['Método de Pago', 'Facturas Vigentes', 'Galones Netos', 'Total Vendido (RD$)']
        );
        foreach ($summary['by_payment'] as $payRow) {
            $summarySheetRows[] = [
                ['value' => $payRow['label'], 'style' => XlsxWorkbookWriter::STYLE_DEFAULT],
                ['value' => $payRow['count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => round($payRow['gallons'], 4), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_DECIMAL4],
                ['value' => round($payRow['total'], 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
            ];
        }
        $summarySheetRows[] = [];

        // Desglose por día
        $sec4Row = count($summarySheetRows) + 1;
        $summaryMerges[] = "A{$sec4Row}:H{$sec4Row}";
        $summarySheetRows[] = [['value' => '4. RESUMEN DIARIO', 'style' => XlsxWorkbookWriter::STYLE_SECTION]];
        $summarySheetRows[] = array_map(
            static fn (string $h): array => ['value' => $h, 'style' => XlsxWorkbookWriter::STYLE_HEADER],
            ['Fecha', 'Total Docs', 'Vigentes', 'Anuladas', 'Galones Netos', 'Subtotal (RD$)', 'ITBIS (RD$)', 'Total Neto (RD$)']
        );
        foreach ($summary['by_day'] as $dayRow) {
            $summarySheetRows[] = [
                ['value' => $dayRow['label'], 'style' => XlsxWorkbookWriter::STYLE_CENTER],
                ['value' => $dayRow['count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => $dayRow['valid_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => $dayRow['voided_count'], 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_INTEGER],
                ['value' => round($dayRow['gallons'], 4), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_DECIMAL4],
                ['value' => round($dayRow['subtotal'], 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
                ['value' => round($dayRow['tax'], 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
                ['value' => round($dayRow['total'], 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_CURRENCY],
            ];
        }

        $writer->addSheet(
            name: 'Resumen',
            rows: $summarySheetRows,
            freezeRow: 3,
            autoFilter: null,
            colWidths: [
                0 => 28,
                1 => 34,
                2 => 26,
                3 => 16,
                4 => 16,
                5 => 16,
                6 => 18,
                7 => 18,
            ],
            merges: $summaryMerges
        );

        // ============================================================
        // HOJA 3: DETALLE DE ÍTEMS
        // ============================================================
        $lastItemDataRow = count($itemRows);
        $itemRows[] = [
            ['value' => 'TOTALES NETOS (excluye anuladas)', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => $itemRowNum.' línea(s)', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => round($netItemQty, 4), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_DECIMAL4],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => '', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_LABEL],
            ['value' => round($netItemTotal, 2), 'type' => 'n', 'style' => XlsxWorkbookWriter::STYLE_TOTAL_CURRENCY],
        ];

        $writer->addSheet(
            name: 'Detalle_Items',
            rows: $itemRows,
            freezeRow: 4,
            autoFilter: ['row' => 4, 'from_col' => 0, 'to_col' => count($itemHeaders) - 1, 'to_row' => $lastItemDataRow],
            colWidths: [
                0 => 18,
                1 => 18,
                2 => 8,
                3 => 16,
                4 => 28,
                5 => 14,
                6 => 34,
                7 => 14,
                8 => 18,
                9 => 12,
                10 => 18,
            ],
            merges: ['A1:K1', 'A2:K2']
        );

        return $writer;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: string, 2: string}
     */
    private function allocateExportFile(Company $company, array $filters, string $extension): array
    {
        $rncDigits = preg_replace('/\D+/', '', (string) $company->tax_id) ?: ('company_'.$company->id);
        $periodSlug = $this->periodSlug($filters);
        $stamp = now()->format('Ymd_His').'_'.substr(bin2hex(random_bytes(3)), 0, 6);

        $directory = "invoice-exports/company_{$company->id}";
        Storage::disk('local')->makeDirectory($directory);
        $this->pruneOldExports($directory, 384); // Conservar 16 días para cubrir enlaces firmados de hasta 15 días por correo mensual

        $fileName = "facturas-vendidas-{$rncDigits}-{$periodSlug}-{$stamp}.{$extension}";
        $relativePath = "{$directory}/{$fileName}";
        $fullPath = Storage::disk('local')->path($relativePath);

        $dir = dirname($fullPath);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio de exportaciones: {$dir}");
        }

        return [$fileName, $relativePath, $fullPath];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function periodSlug(array $filters): string
    {
        if (! empty($filters['invoice_ids'])) {
            return 'seleccion_'.count($filters['invoice_ids']).'_facturas';
        }

        $from = (string) ($filters['date_from'] ?? now()->toDateString());
        $to = (string) ($filters['date_to'] ?? now()->toDateString());

        return $from === $to ? $from : "{$from}_al_{$to}";
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function periodLabel(array $filters): string
    {
        if (! empty($filters['invoice_ids'])) {
            return count($filters['invoice_ids']).' factura(s) seleccionada(s) manualmente';
        }

        /** @var Carbon $from */
        $from = $filters['from_carbon'];
        /** @var Carbon $to */
        $to = $filters['to_carbon'];

        return $from->format('d/m/Y').' al '.$to->format('d/m/Y');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function activeFiltersDescription(array $filters): string
    {
        $parts = [];
        if (! empty($filters['invoice_ids'])) {
            $parts[] = 'Selección manual: '.count($filters['invoice_ids']).' factura(s)';
        } else {
            $scopeKey = (string) ($filters['scope'] ?? 'sales');
            $parts[] = 'Alcance: '.(self::SCOPE_LABELS[$scopeKey] ?? $scopeKey);
            $envKey = (string) ($filters['ecf_env'] ?? 'all');
            if ($envKey !== 'all') {
                $parts[] = 'Ambiente: '.(self::ECF_ENV_LABELS[$envKey] ?? $envKey);
            }
            if (filled($filters['document_type'] ?? null)) {
                $parts[] = 'Tipo: '.$filters['document_type'];
            }
            if (filled($filters['status'] ?? null)) {
                $parts[] = 'Estado: '.($filters['status'] === 'voided' ? 'Solo anuladas' : 'Solo emitidas vigentes');
            }
            if (filled($filters['payment_method'] ?? null)) {
                $parts[] = 'Pago: '.(self::PAYMENT_METHOD_LABELS[$filters['payment_method']] ?? strtoupper((string) $filters['payment_method']));
            }
            if (filled($filters['search'] ?? null)) {
                $parts[] = 'Búsqueda: "'.$filters['search'].'"';
            }
        }

        return implode(' · ', $parts);
    }

    private function resolveGallons(Invoice $invoice): float
    {
        if ($invoice->sale && (float) $invoice->sale->gallons > 0) {
            return (float) $invoice->sale->gallons;
        }

        return 0.0;
    }

    private function resolvePaymentMethodKey(Invoice $invoice): string
    {
        if ($invoice->payment_condition === 'credit') {
            return 'credit';
        }

        if ($invoice->sale && filled($invoice->sale->payment_method)) {
            return strtolower((string) $invoice->sale->payment_method);
        }

        return 'cash';
    }

    private function resolvePaymentMethodLabel(Invoice $invoice): string
    {
        $key = $this->resolvePaymentMethodKey($invoice);

        return self::PAYMENT_METHOD_LABELS[$key] ?? strtoupper($key);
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

    private function pruneOldExports(string $directory, int $retentionHours): void
    {
        $cutoff = now()->subHours($retentionHours)->getTimestamp();
        foreach (Storage::disk('local')->files($directory) as $file) {
            try {
                if (Storage::disk('local')->lastModified($file) < $cutoff) {
                    Storage::disk('local')->delete($file);
                }
            } catch (\Throwable) {
                // No bloquear exportación por limpieza secundaria
            }
        }
    }
}
