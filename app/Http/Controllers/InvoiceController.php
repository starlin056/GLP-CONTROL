<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function verify(Invoice $invoice, InvoiceService $service)
    {
        $invoice->load('company');

        return view('invoices.verify', [
            'invoice' => $invoice,
            'isValid' => $service->isValid($invoice),
            'isPreview' => false,
        ]);
    }

    public function qr(Invoice $invoice, InvoiceService $service)
    {
        abort_unless($service->isValid($invoice), 404);

        return response($service->qrPng($service->verificationUrl($invoice)), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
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
