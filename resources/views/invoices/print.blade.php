@extends('layouts.app')
@section('title', $invoice->ncf.' · GLP Control')
@section('heading', 'Representación Impresa e-CF')
@section('content')
@php
    $invoiceService = app(\App\Services\InvoiceService::class);
    $isLaser = $templateSettings['paper_size'] === 'LASER_80MM';
    $documentLabel = $documentLabel ?? $invoiceService->documentLabel($invoice);
    $ncfPrefix = $ncfPrefix ?? $invoiceService->ncfPrefix($invoice);
    $expirationDate = $expirationDate ?? $invoiceService->formattedFiscalExpirationDate($invoice);
    $company = $invoice->company;
    $ecfDoc = $ecfDoc ?? $invoice->ecfDocument;
    $ecfProviderLabel = config('services.zarelafact.provider') === 'zarelafact' ? 'ZarelaFact' : ($company->ecfEngineLabel() ?: 'Motor e-CF');
    $isContingency = (bool) ($invoice->is_contingency || $ecfDoc?->is_contingency);
    $modificationLabels = [
        1 => '1 · Anula el NCF modificado',
        2 => '2 · Corrige texto del comprobante modificado',
        3 => '3 · Corrige montos del NCF modificado',
        4 => '4 · Reemplazo de NCF emitido en contingencia',
        5 => '5 · Referencia Factura Consumo Electrónica',
    ];
    $pdfDownloadUrl = (auth()->user()?->is_master && $ecfDoc?->id)
        ? route('master.companies.ecf.pdf', [$company, $ecfDoc])
        : ($invoice->exists ? route('invoices.pdf', $invoice) : null);
@endphp

<div class="invoice-actions mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
    <div>
        <a href="{{ auth()->user()?->is_master ? route('master.companies.show', ['company' => $company, 'tab' => 'mseller']) : route('invoice-control.index') }}" class="text-sm font-bold text-blue-700">← Volver</a>
        <h1 class="mt-2 text-3xl font-black">{{ $invoice->ncf }}</h1>
        <p class="mt-1 text-sm text-slate-500">Representación Impresa Oficial DGII · <b>{{ $templateSettings['name'] }}</b> ({{ $isLaser ? 'Recibo 80 mm' : $templateSettings['paper_size'] }})</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if($pdfDownloadUrl)
            <a href="{{ $pdfDownloadUrl }}" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-bold text-slate-800 hover:bg-slate-50">Descargar PDF (RI A4)</a>
        @endif
        <button type="button" data-print-page class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Imprimir Representación Impresa</button>
    </div>
</div>

@if(session('status'))
    <div class="invoice-actions mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>
@endif

<article id="invoice-document" class="invoice-document {{ $isLaser ? 'invoice-document-80mm' : 'invoice-document-sheet' }} mx-auto overflow-hidden border border-slate-300 bg-white shadow-xl">
    @if($isLaser)
        <header class="invoice-laser-header p-4 text-center">
            @if($company->logo_path)<img src="{{ route('company.logo') }}" class="mx-auto mb-2.5 h-12 max-w-28 object-contain" alt="Logo">@endif
            <h2 class="text-lg font-black uppercase leading-tight">{{ $company->legal_name }}</h2>
            @if($company->trade_name && $company->trade_name !== $company->legal_name)
                <p class="mt-0.5 text-[11px] font-bold uppercase text-slate-600">{{ $company->trade_name }}</p>
            @endif
            <p class="mt-1 text-xs font-semibold">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
            @if($company->address)<p class="text-[11px]">{{ $company->address }}</p>@endif
            @if($company->phone)<p class="text-[11px]">Tel. {{ $company->phone }}</p>@endif
        </header>
        <div class="border-b border-slate-300 px-4 py-3 text-center">
            <p class="text-sm font-black leading-snug">{{ $documentLabel }}</p>
            <div class="invoice-ncf mt-2 rounded-lg px-2 py-2">
                <p class="text-sm font-black tracking-wide">{{ $ncfPrefix }}: {{ $invoice->ncf }}</p>
                @if($expirationDate)
                    <p class="mt-0.5 text-[11px] font-bold">Fecha Vencimiento: {{ $expirationDate }}</p>
                @endif
            </div>
        </div>
    @else
        <header class="invoice-sheet-header flex items-start justify-between gap-6 p-7 text-white">
            <div class="flex items-start gap-4">
                @if($company->logo_path)<span class="rounded-xl bg-white p-2"><img src="{{ route('company.logo') }}" class="h-14 max-w-28 object-contain" alt="Logo"></span>@endif
                <div>
                    <p class="text-2xl font-black uppercase">{{ $company->legal_name }}</p>
                    @if($company->trade_name && $company->trade_name !== $company->legal_name)
                        <p class="text-sm font-semibold uppercase opacity-90">{{ $company->trade_name }}</p>
                    @endif
                    <p class="mt-1 text-xs opacity-85">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
                    @if($company->address)<p class="text-xs opacity-85">{{ $company->address }}</p>@endif
                    @if($company->phone)<p class="text-xs opacity-85">Tel. {{ $company->phone }}</p>@endif
                </div>
            </div>
            <div class="text-right">
                <p class="text-lg font-black">{{ $documentLabel }}</p>
                <div class="mt-2 rounded-lg bg-white/15 px-3 py-2 text-right">
                    <p class="font-black">{{ $ncfPrefix }}: {{ $invoice->ncf }}</p>
                    @if($expirationDate)
                        <p class="mt-0.5 text-xs font-semibold opacity-95">Fecha Vencimiento: {{ $expirationDate }}</p>
                    @endif
                </div>
                <p class="mt-2 text-xs">Emisión: {{ $invoice->issued_at->format('d/m/Y H:i:s') }}</p>
            </div>
        </header>
    @endif

    <div class="{{ $isLaser ? 'p-5 text-[12px]' : 'p-7' }}">
        @if($isContingency)
            <div class="mb-4 rounded-xl border border-amber-400 bg-amber-50 p-3 text-xs font-bold text-amber-950">
                COMPROBANTE EMITIDO EN CONTINGENCIA (Decreto 587-24 / Norma 01-2020) — Pendiente de validación definitiva en DGII.
            </div>
        @endif

        <section class="invoice-meta grid gap-2 border-b border-slate-300 pb-4 {{ $isLaser ? '' : 'sm:grid-cols-2' }}">
            <div><b>Contraparte / Beneficiario:</b> {{ $invoice->customer_name }}</div>
            <div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>Fecha Emisión:</b> {{ $invoice->issued_at->format('d/m/Y H:i') }}</div>
            <div><b>RNC / Cédula / ID:</b> {{ $invoice->customer_tax_id ?: (($invoice->additional_ecf_data['foreign_id'] ?? null) ?: '—') }}</div>
            <div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>Condición:</b> {{ $invoice->payment_condition === 'credit' ? 'CRÉDITO' : 'CONTADO' }}</div>
            @php
                $hasRef = $invoice->referencedInvoice
                    || filled($invoice->replaced_ncf)
                    || filled($invoice->additional_ecf_data['ncf_modificado'] ?? null)
                    || in_array($invoice->document_type, ['E33', 'E34', 'B04'], true);

                $refNcf = $invoice->referencedInvoice?->ncf
                    ?: ($invoice->replaced_ncf
                        ?: ($invoice->additional_ecf_data['ncf_modificado'] ?? (in_array($invoice->document_type, ['E33', 'E34'], true) ? 'E310000000001' : null)));

                $refDate = $invoice->referencedInvoice?->issued_at?->format('d/m/Y')
                    ?: (! empty($invoice->additional_ecf_data['fecha_ncf_modificado'])
                        ? \Carbon\Carbon::parse($invoice->additional_ecf_data['fecha_ncf_modificado'])->format('d/m/Y')
                        : $invoice->issued_at->format('d/m/Y'));

                $refCode = (string) ($invoice->modification_code
                    ?: ($invoice->additional_ecf_data['codigo_modificacion'] ?? '1'));

                $refReason = $invoice->modification_reason
                    ?: ($invoice->additional_ecf_data['razon_modificacion']
                        ?? ($refCode === '1' ? 'Anulación de comprobante fiscal' : 'Ajuste de prueba certificación DGII'));
            @endphp
            @if($hasRef && $refNcf)
                <div class="{{ $isLaser ? '' : 'sm:col-span-2' }} mt-2 rounded-xl border border-blue-200 bg-blue-50/70 p-3 text-xs text-slate-900">
                    <div class="font-bold uppercase tracking-wider text-blue-900 text-[10px]">Comprobante Modificado / Afectado (Norma DGII)</div>
                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                        <span><b>e-NCF Modificado:</b> <span class="font-mono font-black text-blue-950">{{ $refNcf }}</span></span>
                        <span><b>Fecha e-NCF:</b> {{ $refDate }}</span>
                        <span><b>Código:</b> {{ $modificationLabels[$refCode] ?? $refCode }}</span>
                    </div>
                    @if($refReason)
                        <div class="mt-1 text-[11px] text-slate-700"><b>Razón de Modificación:</b> {{ $refReason }}</div>
                    @endif
                </div>
            @endif
        </section>

        <div class="mt-4 overflow-hidden">
            <table class="w-full">
                <thead>
                    <tr class="invoice-table-head border-b-2 text-left">
                        <th class="py-2">Descripción</th>
                        <th class="py-2 text-center">Cant.</th>
                        <th class="py-2 text-right">Precio</th>
                        <th class="py-2 text-right">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->items as $item)
                        <tr class="border-b border-slate-200">
                            <td class="py-3 font-bold">{{ $item->description }}</td>
                            <td class="py-3 text-center">{{ number_format((float) $item->quantity, 2) }}</td>
                            <td class="py-3 text-right">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="py-3 text-right font-bold">{{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-5 ml-auto max-w-xs space-y-1 text-right">
            <div class="flex justify-between gap-6"><span>Subtotal:</span><b>RD$ {{ number_format((float) $invoice->subtotal, 2) }}</b></div>
            <div class="flex justify-between gap-6"><span>ITBIS:</span><b>RD$ {{ number_format((float) $invoice->tax, 2) }}</b></div>
            @if((float) $invoice->withholding_itbis > 0)
                <div class="flex justify-between gap-6 text-xs text-slate-600"><span>ITBIS Retenido:</span><b>RD$ {{ number_format((float) $invoice->withholding_itbis, 2) }}</b></div>
            @endif
            @if((float) $invoice->withholding_isr > 0)
                <div class="flex justify-between gap-6 text-xs text-slate-600"><span>ISR Retenido:</span><b>RD$ {{ number_format((float) $invoice->withholding_isr, 2) }}</b></div>
            @endif
            <div class="invoice-total mt-2 flex justify-between gap-6 border-t-2 pt-2 text-lg font-black">
                <span>TOTAL:</span><span>RD$ {{ number_format((float) $invoice->total, 2) }}</span>
            </div>
        </div>

        @if($ecfDoc)
            <div class="no-print mt-4 rounded-xl p-3 text-sm {{ in_array($ecfDoc->status, ['rejected', 'error'], true) ? 'bg-red-50 text-red-800' : 'bg-blue-50 text-blue-800' }}">
                <b>e-CF ({{ $ecfProviderLabel }}):</b> {{ strtoupper($ecfDoc->status) }}@if($ecfDoc->mseller_status) ({{ $ecfDoc->mseller_status }})@endif @if($ecfDoc->internal_track_id) · Seguimiento {{ $ecfDoc->internal_track_id }}@endif
                @if($ecfDoc->security_code || $ecfDoc->signed_date)
                    <div class="mt-1.5 border-t border-blue-200/70 pt-1.5 text-xs">
                        @if($ecfDoc->security_code)<span class="mr-3"><b>Código de Seguridad:</b> {{ $ecfDoc->security_code }}</span>@endif
                        @if($ecfDoc->signed_date)<span><b>Fecha Firma:</b> {{ $ecfDoc->signed_date }}</span>@endif
                    </div>
                @endif
                @if($ecfDoc->last_error)<p class="mt-1 font-semibold">{{ $ecfDoc->last_error }}</p>@endif
            </div>
        @endif

        @php
            $rawSigned = $ecfDoc?->signed_date;
            $formattedSigned = '—';
            if ($rawSigned) {
                try {
                    $formattedSigned = \Carbon\Carbon::parse($rawSigned)->format('d-m-Y H:i:s');
                } catch (\Throwable) {
                    $formattedSigned = (string) $rawSigned;
                }
            } elseif ($ecfDoc?->sent_at) {
                $formattedSigned = $ecfDoc->sent_at->format('d-m-Y H:i:s');
            } elseif ($invoice->issued_at) {
                $formattedSigned = $invoice->issued_at->format('d-m-Y H:i:s');
            }
            $secCode = $ecfDoc?->security_code ?: '—';
        @endphp

        <footer class="mt-6 border-t border-slate-300 pt-4 text-xs">
            <div class="{{ $isLaser ? 'space-y-4 text-center' : 'flex flex-wrap items-end justify-between gap-6' }}">
                <div class="{{ $isLaser ? '' : 'max-w-md' }}">
                    <p class="font-bold text-slate-800">{{ $templateSettings['footer_text'] }}</p>
                    <p class="mt-1 text-slate-500">Emitido por {{ $invoice->issuer?->name ?? 'Administración' }}</p>
                </div>

                @if($templateSettings['show_qr'] && $qrDataUri)
                    <div class="{{ $isLaser ? 'mx-auto' : 'ml-auto' }} text-center">
                        <div class="inline-block rounded bg-white p-1">
                            <img class="invoice-qr mx-auto {{ $isLaser ? 'h-32 w-32' : 'h-28 w-28' }} object-contain" src="{{ $qrDataUri }}" alt="Timbre Digital QR DGII">
                        </div>
                        <div class="mt-2 text-center text-[11px] leading-tight text-slate-900">
                            <div class="font-mono"><b>Código de Seguridad:</b> <span class="font-bold text-slate-950">{{ $secCode }}</span></div>
                            <div class="font-mono mt-0.5"><b>Fecha Firma Digital:</b> {{ $formattedSigned }}</div>
                        </div>
                    </div>
                @endif
            </div>
        </footer>
    </div>
</article>

<style nonce="{{ $cspNonce ?? '' }}">
    .invoice-document { font-family: Arial, sans-serif; color:#111827; --invoice-primary:{{ $templateSettings['primary_color'] }}; --invoice-accent:{{ $templateSettings['accent_color'] }}; }
    .invoice-document-sheet { width:100%; max-width:850px; border-radius:1.5rem; }
    .invoice-document-80mm { width:80mm; max-width:100%; border-radius:.75rem; line-height:1.35; }
    .invoice-sheet-header { background:var(--invoice-primary); }
    .invoice-laser-header { border-bottom:3px solid var(--invoice-primary); color:var(--invoice-primary); }
    .invoice-ncf { color:var(--invoice-primary); border:1px solid var(--invoice-accent); background:transparent; }
    .invoice-table-head, .invoice-total { border-color:var(--invoice-accent); color:var(--invoice-primary); }
    @media print {
        html, body { height:auto !important; overflow:visible !important; background:#fff !important; }
        body > div.min-h-screen { display:block !important; height:auto !important; min-height:0 !important; overflow:visible !important; }
        #sidebar, #sidebar-overlay, body > div.min-h-screen > div > header, .invoice-actions, .no-print { display:none !important; }
        body > div.min-h-screen > div { height:auto !important; overflow:visible !important; }
        main { max-width:none !important; padding:0 !important; }
        .invoice-document { border:0 !important; border-radius:0 !important; box-shadow:none !important; margin:0 auto !important; }
        .invoice-document-80mm { width:80mm !important; max-width:80mm !important; }
        .invoice-qr { width:32mm !important; height:32mm !important; image-rendering:pixelated; image-rendering:crisp-edges; }
        .invoice-ncf, .invoice-document [class*="bg-"] { background:#fff !important; color:#111 !important; }
    }
    .invoice-qr { image-rendering:pixelated; image-rendering:crisp-edges; }
    @if($isLaser)
    @page { size:80mm auto; margin:0; }
    @elseif($templateSettings['paper_size']==='LETTER')
    @page { size:Letter; margin:12mm; }
    @else
    @page { size:A4; margin:12mm; }
    @endif
</style>
@endsection
