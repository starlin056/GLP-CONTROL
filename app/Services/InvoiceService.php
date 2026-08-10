<?php

namespace App\Services;

use App\Models\Company;
use App\Models\FiscalAuthorization;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\User;
use Carbon\Carbon;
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
    public function issue(User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($user, $data): Invoice {
            $company = Company::findOrFail($user->company_id);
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
                    'document_type' => 'No existe una secuencia fiscal activa, vigente y disponible para este tipo de comprobante.',
                ]);
            }

            $sequence = (int) $authorization->authorized_from + (int) $authorization->used_count;
            $authorization->update(['used_count' => (int) $authorization->used_count + 1]);

            $invoice = Invoice::create([
                'company_id' => $company->id,
                'station_id' => $user->station_id,
                'issued_by' => $user->id,
                'invoice_template_id' => $template?->id,
                'template_snapshot' => $template ? $this->templateSnapshot($template) : null,
                'fiscal_authorization_id' => $authorization->id,
                'public_token' => bin2hex(random_bytes(32)),
                'verification_signature' => '',
                'document_type' => $data['document_type'],
                'ncf' => ($authorization->series ?: $authorization->document_type).str_pad((string) $sequence, 10, '0', STR_PAD_LEFT),
                'sequence' => $sequence,
                'issued_at' => Carbon::parse($data['issued_at'] ?? now()),
                    'customer_name' => $data['customer_name'] ?? 'Consumidor final',
                    'customer_tax_id' => $data['customer_tax_id'] ?? null,
                    'customer_type' => $data['customer_type'] ?? 'consumer',
                    'customer_tax_profile_id' => $data['customer_tax_profile_id'] ?? null,
                    'customer_address' => $data['customer_address'] ?? null,
                    'customer_trade_name' => $data['customer_trade_name'] ?? null,
                    'customer_tax_status' => $data['customer_tax_status'] ?? null,
                'subtotal' => round((float) ($data['subtotal'] ?? 0), 2),
                'tax' => round((float) ($data['tax'] ?? 0), 2),
                'total' => round((float) ($data['total'] ?? 0), 2),
                'currency' => $data['currency'] ?? 'DOP',
                'status' => 'issued',
            ]);

            $invoice->update(['verification_signature' => $this->signatureFor($invoice)]);

            return $invoice->fresh();
        });
    }

    public function verificationUrl(Invoice $invoice): string
    {
        return route('invoices.verify', ['invoice' => $invoice->public_token]);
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
        if (is_array($snapshot) && $snapshot !== []) return $this->normalizeTemplateSettings($snapshot);

        $invoice->loadMissing('template');
        if ($invoice->template) return $this->normalizeTemplateSettings($this->templateSnapshot($invoice->template));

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

        return [
            'id' => $settings['id'] ?? null,
            'code' => (string) ($settings['code'] ?? 'a4_classic'),
            'name' => (string) ($settings['name'] ?? 'Factura clásica'),
            'paper_size' => in_array(($settings['paper_size'] ?? 'A4'), ['A4', 'LETTER', 'LASER_80MM'], true) ? $settings['paper_size'] : 'A4',
            'show_qr' => array_key_exists('show_qr', $settings) ? (bool) $settings['show_qr'] : true,
            'show_tax_breakdown' => array_key_exists('show_tax_breakdown', $settings) ? (bool) $settings['show_tax_breakdown'] : true,
            'footer_text' => trim((string) ($settings['footer_text'] ?? '')) ?: 'Gracias por su compra.',
            'primary_color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $primary) ? $primary : '#111827',
            'accent_color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $accent) ? $accent : '#2563eb',
        ];
    }

    public function qrDataUri(string $url): string
    {
        $qrCode = new QrCode(
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        );

        return (new PngWriter())->write($qrCode)->getDataUri();
    }

    public function qrPng(string $url): string
    {
        $qrCode = new QrCode(
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 500,
            margin: 16,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        );

        return (new PngWriter())->write($qrCode)->getString();
    }
}
