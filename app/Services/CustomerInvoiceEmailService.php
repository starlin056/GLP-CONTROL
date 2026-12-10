<?php

namespace App\Services;

use App\Models\Invoice;
use App\Notifications\CustomerInvoiceMailNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Envía comprobantes fiscales oficiales (PDF + XML opcional B2B) al correo del cliente.
 */
class CustomerInvoiceEmailService
{
    public function __construct(private readonly InvoiceService $invoiceService) {}

    public function resolveTargetEmail(Invoice $invoice): ?string
    {
        $invoice->loadMissing('customer');
        $candidates = [
            $invoice->customer_email,
            $invoice->customer?->email,
        ];

        foreach ($candidates as $candidate) {
            $email = trim((string) $candidate);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    /**
     * Envía automáticamente tras la venta solo si la empresa lo tiene habilitado y el cliente tiene correo válido.
     */
    public function sendIfEnabled(int $invoiceId): bool
    {
        $invoice = Invoice::with(['company', 'customer', 'ecfDocument'])->find($invoiceId);
        if (! $invoice || ! $invoice->company?->auto_email_invoices) {
            return false;
        }

        $email = $this->resolveTargetEmail($invoice);
        if ($email === null) {
            return false;
        }

        try {
            return $this->sendToEmail($invoice, $email);
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar automáticamente la factura al correo del cliente.', [
                'invoice_id' => $invoice->id,
                'ncf' => $invoice->ncf,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function sendToEmail(Invoice $invoice, string $email, ?bool $forceAttachXml = null): bool
    {
        $email = trim($email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Dirección de correo inválida para envío de comprobante.');
        }

        $invoice->loadMissing(['company', 'ecfDocument']);

        $pdfBytes = $this->invoiceService->renderRiPdf($invoice);
        $rnc = preg_replace('/\D+/', '', (string) $invoice->company?->tax_id) ?: 'RNC';
        $pdfFilename = "RI_{$rnc}_{$invoice->ncf}.pdf";

        [$xmlBytes, $xmlFilename] = $this->resolveXmlAttachment($invoice, $rnc, $forceAttachXml);

        Notification::route('mail', $email)->notifyNow(
            new CustomerInvoiceMailNotification($invoice, $pdfBytes, $pdfFilename, $xmlBytes, $xmlFilename)
        );

        $invoice->forceFill([
            'customer_email' => $invoice->customer_email ?: $email,
            'emailed_at' => now(),
            'emailed_to' => $email,
        ])->save();

        return true;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveXmlAttachment(Invoice $invoice, string $rnc, ?bool $forceAttachXml): array
    {
        $shouldAttach = $forceAttachXml ?? ((bool) $invoice->company?->auto_email_attach_xml && $invoice->document_type !== 'E32');
        if (! $shouldAttach) {
            return [null, null];
        }

        $signedXml = trim((string) ($invoice->ecfDocument?->signed_xml ?? ''));
        if ($signedXml === '') {
            return [null, null];
        }

        return [$signedXml, "{$rnc}{$invoice->ncf}.xml"];
    }
}
