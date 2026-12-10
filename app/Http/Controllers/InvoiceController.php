<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\AuditService;
use App\Services\CustomerInvoiceEmailService;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function verify(Invoice $invoice, InvoiceService $service)
    {
        $invoice->load(['company', 'ecfDocument']);

        return view('invoices.verify', [
            'invoice' => $invoice,
            'isValid' => $service->isValid($invoice),
            'isPreview' => false,
        ]);
    }

    public function qr(Invoice $invoice, InvoiceService $service)
    {
        abort_unless($service->isValid($invoice), 404);
        $invoice->loadMissing('ecfDocument');

        return response($service->qrPng($service->officialQrUrl($invoice)), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function showPrint(Request $request, Invoice $invoice, InvoiceService $service)
    {
        abort_unless($request->user()->can('invoice_control.view'), 403);
        abort_unless((int) $invoice->company_id === (int) $request->user()->company_id, 404);

        $invoice->load(['company', 'station', 'items', 'ecfDocument', 'referencedInvoice', 'fiscalAuthorization', 'template', 'issuer']);
        $qrDataUri = $service->qrDataUri($service->officialQrUrl($invoice));
        $templateSettings = $service->templateSettings($invoice);
        $expirationDate = $service->formattedFiscalExpirationDate($invoice);
        $documentLabel = $service->documentLabel($invoice);
        $ncfPrefix = $service->ncfPrefix($invoice);

        return view('invoices.print', compact('invoice', 'qrDataUri', 'templateSettings', 'expirationDate', 'documentLabel', 'ncfPrefix'));
    }

    public function downloadPdf(Request $request, Invoice $invoice, InvoiceService $service)
    {
        abort_unless(
            $request->user()->can('sales.view')
            || $request->user()->can('invoice_control.view')
            || $request->user()->can('reports.view'),
            403
        );
        abort_unless((int) $invoice->company_id === (int) $request->user()->company_id, 404);

        $pdf = $service->renderRiPdf($invoice);
        $rnc = preg_replace('/\D+/', '', (string) $invoice->company?->tax_id) ?: 'RNC';
        $filename = "RI_{$rnc}_{$invoice->ncf}.pdf";

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function sendEmail(Request $request, Invoice $invoice, CustomerInvoiceEmailService $mailer, AuditService $audit)
    {
        abort_unless(
            $request->user()->can('sales.view') || $request->user()->can('invoice_control.view'),
            403
        );
        abort_unless((int) $invoice->company_id === (int) $request->user()->company_id, 404);

        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $targetEmail = trim((string) ($data['email'] ?? ''));
        if ($targetEmail === '') {
            $targetEmail = $mailer->resolveTargetEmail($invoice) ?? '';
        }
        if ($targetEmail === '') {
            throw ValidationException::withMessages([
                'email' => 'Indique el correo del cliente para enviar el comprobante.',
            ]);
        }

        try {
            $mailer->sendToEmail($invoice, $targetEmail);
        } catch (\Throwable $e) {
            Log::warning('Error enviando factura manualmente por correo.', [
                'invoice_id' => $invoice->id,
                'email' => $targetEmail,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors(['email' => 'No se pudo enviar el correo: '.$e->getMessage()]);
        }

        $audit->record($request, 'emailed', 'invoices', $invoice, [
            'ncf' => $invoice->ncf,
            'emailed_to' => $targetEmail,
        ]);

        return back()->with('status', "Comprobante {$invoice->ncf} enviado correctamente a {$targetEmail}.");
    }

    public function previewQr(InvoiceService $service)
    {
        return response($service->qrPng(route('invoices.verify.preview')), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function preview()
    {
        return view('invoices.verify', ['invoice' => null, 'isValid' => false, 'isPreview' => true]);
    }
}
