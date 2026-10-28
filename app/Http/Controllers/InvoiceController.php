<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\Request;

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

        $invoice->load(['company', 'station', 'items', 'ecfDocument', 'referencedInvoice', 'template', 'issuer']);
        $qrDataUri = $service->qrDataUri($service->officialQrUrl($invoice));
        $templateSettings = $service->templateSettings($invoice);

        return view('invoices.print', compact('invoice', 'qrDataUri', 'templateSettings'));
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
