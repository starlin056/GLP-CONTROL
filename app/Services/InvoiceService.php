<?php

namespace App\Services;

use App\Jobs\SendEcfDocument;
use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\FiscalAuthorization;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\User;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private readonly ?LicenseService $licenseService = null
    ) {}

    private function getLicenseService(): LicenseService
    {
        return $this->licenseService ?? app(LicenseService::class);
    }

    public function issue(User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($user, $data): Invoice {
            $company = Company::findOrFail($user->company_id);

            $usage = $this->getLicenseService()->getFiscalInvoiceUsage($company);

            if (! empty($usage['is_hard_limit_reached'])) {
                throw ValidationException::withMessages([
                    'document_type' => "Ha alcanzado el tope máximo operativo de {$usage['hard_max']} comprobantes fiscales para este ciclo de facturación. Contacte al administrador del sistema para ampliar su capacidad.",
                ]);
            }

            if ($usage['is_limit_reached'] && ! $usage['allow_overage']) {
                throw ValidationException::withMessages([
                    'document_type' => "Ha alcanzado el límite de {$usage['included']} facturas con comprobante fiscal incluidas en su plan actual. Para continuar emitiendo comprobantes, contacte al administrador o renueve su suscripción.",
                ]);
            }

            app(EcfValidationService::class)->validateBeforeIssue($company, $data);

            $template = $company->selected_invoice_template_id
                ? InvoiceTemplate::where('company_id', $company->id)->whereKey($company->selected_invoice_template_id)->where('active', true)->first()
                : null;

            $authorization = FiscalAuthorization::query()
                ->where('company_id', $company->id)
                ->where('document_type', $data['document_type'])
                ->where('active', true)
                ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
                ->where(function ($query) {
                    $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $authorization) {
                throw ValidationException::withMessages([
                    'document_type' => 'No existe una secuencia fiscal activa, vigente y disponible para este tipo de comprobante ('.$data['document_type'].').',
                ]);
            }

            $sequence = (int) $authorization->authorized_from + (int) $authorization->used_count;
            $authorization->update(['used_count' => (int) $authorization->used_count + 1]);

            $issuedAt = Carbon::parse($data['issued_at'] ?? now());
            $refInvoiceId = $data['reference_invoice_id'] ?? null;
            $indicadorNotaCredito = $data['indicador_nota_credito'] ?? null;

            if ($data['document_type'] === 'E34' && $indicadorNotaCredito === null && $refInvoiceId) {
                $refInv = Invoice::find($refInvoiceId);
                if ($refInv?->issued_at) {
                    $indicadorNotaCredito = $refInv->issued_at->diffInDays($issuedAt) > 30 ? 1 : 0;
                }
            }

            $isSerieBContingency = str_starts_with((string) $data['document_type'], 'B') && $company->contingency_mode === 'serie_b_15d';

            $invoice = Invoice::create([
                'company_id' => $company->id,
                'station_id' => $data['station_id'] ?? $user->station_id,
                'issued_by' => $user->id,
                'invoice_template_id' => $template?->id,
                'template_snapshot' => $template ? $this->templateSnapshot($template) : null,
                'fiscal_authorization_id' => $authorization->id,
                'reference_invoice_id' => $refInvoiceId,
                'modification_code' => $data['modification_code'] ?? null,
                'modification_reason' => $data['modification_reason'] ?? null,
                'indicador_nota_credito' => $indicadorNotaCredito,
                'public_token' => bin2hex(random_bytes(32)),
                'verification_signature' => '',
                'document_type' => $data['document_type'],
                'ncf' => ($authorization->series ?: $authorization->document_type).str_pad((string) $sequence, 10, '0', STR_PAD_LEFT),
                'sequence' => $sequence,
                'issued_at' => $issuedAt,
                'customer_name' => $data['customer_name'] ?? ($data['document_type'] === 'E43' ? $company->legal_name : 'Consumidor final'),
                'customer_tax_id' => $data['customer_tax_id'] ?? null,
                'customer_type' => $data['customer_type'] ?? 'consumer',
                'customer_tax_profile_id' => $data['customer_tax_profile_id'] ?? null,
                'customer_address' => $data['customer_address'] ?? null,
                'customer_email' => filled($data['customer_email'] ?? null) ? trim((string) $data['customer_email']) : null,
                'customer_trade_name' => $data['customer_trade_name'] ?? null,
                'customer_tax_status' => $data['customer_tax_status'] ?? null,
                'subtotal' => round((float) ($data['subtotal'] ?? 0), 2),
                'tax' => round((float) ($data['tax'] ?? 0), 2),
                'withholding_itbis' => round((float) ($data['withholding_itbis'] ?? 0), 2),
                'withholding_isr' => round((float) ($data['withholding_isr'] ?? 0), 2),
                'total' => round((float) ($data['total'] ?? 0), 2),
                'currency' => $data['currency'] ?? 'DOP',
                'foreign_currency' => $data['foreign_currency'] ?? null,
                'exchange_rate' => isset($data['exchange_rate']) && $data['exchange_rate'] !== '' ? (float) $data['exchange_rate'] : null,
                'payment_condition' => $data['payment_condition'] ?? 'cash',
                'additional_ecf_data' => $data['additional_ecf_data'] ?? null,
                'is_contingency' => (bool) ($data['is_contingency'] ?? $isSerieBContingency),
                'contingency_type' => $data['contingency_type'] ?? ($isSerieBContingency ? 'serie_b_15d' : null),
                'replaced_ncf' => $data['replaced_ncf'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'status' => 'issued',
            ]);

            foreach ($data['items'] ?? [] as $item) {
                $invoice->items()->create([
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_code' => $item['unit_code'] ?? '43',
                    'good_or_service' => $item['good_or_service'] ?? 1,
                    'billing_indicator' => $item['billing_indicator'] ?? null,
                    'unit_price' => $item['unit_price'],
                    'tax_rate' => $item['tax_rate'] ?? 0,
                    'withholding_itbis' => $item['withholding_itbis'] ?? 0,
                    'withholding_isr' => $item['withholding_isr'] ?? 0,
                    'line_total' => $item['line_total'],
                ]);
            }

            $invoice->update(['verification_signature' => $this->signatureFor($invoice)]);

            return $invoice->fresh(['items', 'fiscalAuthorization', 'company']);
        });
    }

    /**
     * Emite un comprobante administrativo (E33, E34, E41, E43, E47 o reemplazo de contingencia)
     * y lo transmite a MSeller / proveedor activo si aplica.
     */
    public function issueAdministrativeEcf(User $user, array $data): Invoice
    {
        $invoice = $this->issue($user, $data);

        if ($invoice->isElectronic()) {
            $this->registerAndDispatchEcf($invoice, null, null, $user->id, true);
        }

        return $invoice->fresh(['ecfDocument', 'items']);
    }

    /**
     * Crea el registro EcfDocument y ejecuta firma rápida (o encola en contingencia si falla red).
     */
    public function registerAndDispatchEcf(
        Invoice $invoice,
        ?int $saleId = null,
        ?int $cashShiftId = null,
        ?int $issuedBy = null,
        bool $attemptFastSync = true
    ): ?EcfDocument {
        $company = $invoice->company ?: Company::find($invoice->company_id);
        $isZarelaFact = (bool) config('services.zarelafact.enabled')
            && config('services.zarelafact.provider') === 'zarelafact';
        $mseller = app(MSellerEcfService::class);

        $ecfProviderEnabled = $isZarelaFact || $mseller->enabled($company);
        if (! $ecfProviderEnabled || ! $invoice->isElectronic()) {
            return null;
        }

        // Si en entorno de pruebas MSeller está habilitado pero sin credenciales configuradas, no crear ni fallar
        if (! $isZarelaFact && ! $mseller->isConfigured($company)) {
            return null;
        }

        $environment = $isZarelaFact
            ? (string) config('services.zarelafact.environment', 'testecf')
            : $mseller->resolveEnvironment($company);

        $ecfDocument = EcfDocument::create([
            'company_id' => $invoice->company_id,
            'invoice_id' => $invoice->id,
            'sale_id' => $saleId,
            'cash_shift_id' => $cashShiftId,
            'issued_by' => $issuedBy ?? $invoice->issued_by,
            'environment' => $environment,
            'document_type' => $invoice->document_type,
            'encf' => $invoice->ncf,
            'status' => 'pending',
        ]);

        if (! $isZarelaFact && $attemptFastSync) {
            $fastTimeout = (int) config('services.mseller.pos_sync_timeout', 6);
            $docId = $ecfDocument->id;
            DB::afterCommit(static function () use ($docId, $fastTimeout): void {
                try {
                    SendEcfDocument::dispatchSync($docId, $fastTimeout);
                } catch (\Throwable) {
                    // Si ocurre un error no recuperable tras el commit de la venta, queda registrado en EcfDocument para reintento
                }
            });
        } else {
            SendEcfDocument::dispatch($ecfDocument->id)->afterCommit();
        }

        return $ecfDocument->fresh();
    }

    public function verificationUrl(Invoice $invoice): string
    {
        return route('invoices.verify', ['invoice' => $invoice->public_token]);
    }

    /**
     * Retorna la URL oficial del portal DGII firmada por MSeller cuando el e-CF está firmado,
     * o la URL interna de verificación en caso contrario.
     */
    public function officialQrUrl(Invoice $invoice): string
    {
        $invoice->loadMissing('ecfDocument');
        if (filled($invoice->ecfDocument?->qr_url)) {
            return (string) $invoice->ecfDocument->qr_url;
        }

        return $this->verificationUrl($invoice);
    }

    public function signatureFor(Invoice $invoice): string
    {
        $payload = implode('|', [
            $invoice->public_token,
            $invoice->company_id,
            $invoice->document_type,
            $invoice->ncf,
            $invoice->issued_at?->toIso8601String(),
            $invoice->customer_name,
            $invoice->customer_tax_id,
            $invoice->customer_type,
            $invoice->customer_address,
            $invoice->customer_trade_name,
            $invoice->customer_tax_status,
            number_format((float) $invoice->subtotal, 2, '.', ''),
            number_format((float) $invoice->tax, 2, '.', ''),
            number_format((float) $invoice->total, 2, '.', ''),
            $invoice->currency,
            $invoice->status,
        ]);

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    public function isValid(Invoice $invoice): bool
    {
        return $invoice->status === 'issued'
            && filled($invoice->verification_signature)
            && hash_equals($invoice->verification_signature, $this->signatureFor($invoice));
    }

    public function templateSettings(Invoice $invoice): array
    {
        $snapshot = $invoice->template_snapshot;
        if (is_array($snapshot) && $snapshot !== []) {
            return $this->normalizeTemplateSettings($snapshot);
        }

        $invoice->loadMissing('template');
        if ($invoice->template) {
            return $this->normalizeTemplateSettings($this->templateSnapshot($invoice->template));
        }

        return $this->normalizeTemplateSettings([]);
    }

    public function activeTemplateSettings(Company $company): array
    {
        $company->loadMissing('selectedInvoiceTemplate');
        $template = $company->selectedInvoiceTemplate;

        if (! $template || ! $template->active) {
            return $this->normalizeTemplateSettings([]);
        }

        return $this->normalizeTemplateSettings($this->templateSnapshot($template));
    }

    private function templateSnapshot(InvoiceTemplate $template): array
    {
        return [
            'id' => $template->id,
            'code' => $template->code,
            'name' => $template->name,
            'paper_size' => $template->paper_size,
            'show_qr' => (bool) $template->show_qr,
            'show_tax_breakdown' => (bool) $template->show_tax_breakdown,
            'footer_text' => $template->footer_text,
            'primary_color' => $template->primary_color,
            'accent_color' => $template->accent_color,
        ];
    }

    private function normalizeTemplateSettings(array $settings): array
    {
        $primary = (string) ($settings['primary_color'] ?? '#111827');
        $accent = (string) ($settings['accent_color'] ?? '#2563eb');
        $paperSize = (string) ($settings['paper_size'] ?? 'A4');

        return [
            'id' => $settings['id'] ?? null,
            'code' => (string) ($settings['code'] ?? 'a4_classic'),
            'name' => (string) ($settings['name'] ?? 'Factura clásica'),
            'paper_size' => in_array($paperSize, ['A4', 'LETTER', 'LASER_80MM'], true) ? $paperSize : 'A4',
            'show_qr' => array_key_exists('show_qr', $settings) ? (bool) $settings['show_qr'] : true,
            'show_tax_breakdown' => array_key_exists('show_tax_breakdown', $settings) ? (bool) $settings['show_tax_breakdown'] : true,
            'footer_text' => trim((string) ($settings['footer_text'] ?? '')) ?: 'Gracias por su compra.',
            'primary_color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $primary) ? $primary : '#111827',
            'accent_color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $accent) ? $accent : '#2563eb',
        ];
    }

    public function documentLabel(Invoice $invoice): string
    {
        return match (strtoupper((string) $invoice->document_type)) {
            'E31' => 'Factura de Crédito Fiscal Electrónico',
            'E32' => 'Factura de Consumo Electrónica',
            'E33' => 'Nota de Débito Electrónica',
            'E34' => 'Nota de Crédito Electrónica',
            'E41' => 'Comprobante de Compras Electrónico',
            'E43' => 'Comprobante para Gastos Menores Electrónico',
            'E44' => 'Comprobante para Regímenes Especiales Electrónico',
            'E45' => 'Comprobante Gubernamental Electrónico',
            'E46' => 'Comprobante para Exportaciones Electrónico',
            'E47' => 'Comprobante para Pagos al Exterior Electrónico',
            'B01' => 'Factura de crédito fiscal',
            'B02' => 'Factura de consumo',
            'B04' => 'Nota de crédito (Contingencia)',
            'B14' => 'Regímenes Especiales',
            'B15' => 'Factura gubernamental',
            default => (string) $invoice->document_type,
        };
    }

    public function ncfPrefix(Invoice $invoice): string
    {
        return $invoice->isElectronic() ? 'e-NCF' : 'NCF';
    }

    /**
     * Retorna la fecha de vencimiento de secuencia según normativa DGII.
     * En Facturas de Consumo Electrónicas (E32) se omite por disposición DGII.
     */
    public function fiscalExpirationDate(Invoice $invoice): ?Carbon
    {
        $docType = strtoupper((string) $invoice->document_type);
        if ($docType === 'E32') {
            return null;
        }

        if ($invoice->fiscal_authorization_id) {
            $invoice->loadMissing('fiscalAuthorization');
        }
        $invoice->loadMissing('ecfDocument');

        $candidates = [
            $invoice->fiscalAuthorization?->valid_until,
            data_get($invoice->additional_ecf_data, 'fecha_vencimiento_secuencia'),
            data_get($invoice->ecfDocument?->document_payload, 'ECF.Encabezado.IdDoc.FechaVencimientoSecuencia'),
        ];

        foreach ($candidates as $rawDate) {
            if ($rawDate instanceof \DateTimeInterface) {
                return Carbon::instance($rawDate);
            }

            $value = trim((string) ($rawDate ?? ''));
            if ($value === '') {
                continue;
            }

            try {
                if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $value)) {
                    return Carbon::createFromFormat('d-m-Y', $value);
                }

                return Carbon::parse($value);
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    public function formattedFiscalExpirationDate(Invoice $invoice): ?string
    {
        return $this->fiscalExpirationDate($invoice)?->format('d-m-Y');
    }

    private ?Options $riDompdfOptions = null;

    public function renderRiPdf(Invoice $invoice, ?EcfDocument $ecfDoc = null, ?array $templateSettings = null): string
    {
        $invoice->loadMissing(['company', 'items', 'ecfDocument', 'referencedInvoice', 'fiscalAuthorization', 'template']);
        $ecfDoc ??= $invoice->ecfDocument;
        $qrUrl = $ecfDoc?->qr_url ?: $this->officialQrUrl($invoice);
        $qrDataUri = $this->qrDataUriCompact($qrUrl);
        $templateSettings ??= $this->templateSettings($invoice);
        $expirationDate = $this->formattedFiscalExpirationDate($invoice);
        $documentLabel = $this->documentLabel($invoice);
        $ncfPrefix = $this->ncfPrefix($invoice);

        $html = view('invoices.ri_pdf', compact(
            'invoice',
            'ecfDoc',
            'qrDataUri',
            'templateSettings',
            'expirationDate',
            'documentLabel',
            'ncfPrefix'
        ))->render();

        if ($this->riDompdfOptions === null) {
            $tempDir = storage_path('app/dompdf');
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }

            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'Helvetica');
            $options->set('tempDir', $tempDir);
            $options->set('fontDir', $tempDir);
            $options->set('fontCache', $tempDir);
            $this->riDompdfOptions = $options;
        }

        $dompdf = new Dompdf($this->riDompdfOptions);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    public function qrDataUri(string $url): string
    {
        return $this->buildQrDataUri($url, 360, 16);
    }

    public function qrDataUriCompact(string $url): string
    {
        return $this->buildQrDataUri($url, 180, 8);
    }

    public function qrPng(string $url): string
    {
        return $this->buildQrResult($url, 500, 16)->getString();
    }

    private function buildQrDataUri(string $url, int $size, int $margin): string
    {
        return $this->buildQrResult($url, $size, $margin)->getDataUri();
    }

    private function buildQrResult(string $url, int $size, int $margin): \Endroid\QrCode\Writer\Result\ResultInterface
    {
        $qrCode = new QrCode(
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: $margin,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        );

        return (new PngWriter())->write($qrCode);
    }

    public function createCreditNote(Invoice $originalInvoice, User $user, string $reason): ?Invoice
    {
        $company = Company::find($originalInvoice->company_id);
        if ($company) {
            $usage = $this->getLicenseService()->getFiscalInvoiceUsage($company);
            if (! empty($usage['is_hard_limit_reached']) || ($usage['is_limit_reached'] && ! $usage['allow_overage'])) {
                return null;
            }
        }

        $authorization = FiscalAuthorization::query()
            ->where('company_id', $originalInvoice->company_id)
            ->where('document_type', 'E34')
            ->where('active', true)
            ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
            ->where(function ($query) {
                $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (! $authorization) {
            return null;
        }

        $sequence = (int) $authorization->authorized_from + (int) $authorization->used_count;
        $authorization->update(['used_count' => (int) $authorization->used_count + 1]);

        $indNotaCredito = $originalInvoice->issued_at && $originalInvoice->issued_at->diffInDays(now()) > 30 ? 1 : 0;

        $creditNote = Invoice::create([
            'company_id' => $originalInvoice->company_id,
            'station_id' => $originalInvoice->station_id,
            'issued_by' => $user->id,
            'invoice_template_id' => $originalInvoice->invoice_template_id,
            'template_snapshot' => $originalInvoice->template_snapshot,
            'fiscal_authorization_id' => $authorization->id,
            'reference_invoice_id' => $originalInvoice->id,
            'modification_code' => '1',
            'modification_reason' => $reason,
            'indicador_nota_credito' => $indNotaCredito,
            'public_token' => bin2hex(random_bytes(32)),
            'verification_signature' => '',
            'document_type' => 'E34',
            'ncf' => ($authorization->series ?: 'E34').str_pad((string) $sequence, 10, '0', STR_PAD_LEFT),
            'sequence' => $sequence,
            'issued_at' => now(),
            'customer_name' => $originalInvoice->customer_name,
            'customer_tax_id' => $originalInvoice->customer_tax_id,
            'customer_type' => $originalInvoice->customer_type,
            'customer_tax_profile_id' => $originalInvoice->customer_tax_profile_id,
            'customer_address' => $originalInvoice->customer_address,
            'customer_trade_name' => $originalInvoice->customer_trade_name,
            'customer_tax_status' => $originalInvoice->customer_tax_status,
            'subtotal' => $originalInvoice->subtotal,
            'tax' => $originalInvoice->tax,
            'total' => $originalInvoice->total,
            'currency' => $originalInvoice->currency ?: 'DOP',
            'status' => 'issued',
        ]);

        $originalInvoice->loadMissing('items');
        foreach ($originalInvoice->items as $origItem) {
            $creditNote->items()->create([
                'description' => $origItem->description,
                'quantity' => $origItem->quantity,
                'unit_code' => $origItem->unit_code ?: '43',
                'good_or_service' => $origItem->good_or_service ?: 1,
                'billing_indicator' => $origItem->billing_indicator,
                'unit_price' => $origItem->unit_price,
                'tax_rate' => $origItem->tax_rate,
                'line_total' => $origItem->line_total,
            ]);
        }

        $creditNote->update(['verification_signature' => $this->signatureFor($creditNote)]);

        return $creditNote->fresh(['items', 'referenceInvoice', 'company']);
    }
}
