@extends('layouts.app')
@section('title', $invoice->ncf.' · GLP Control')
@section('heading', 'Representación Impresa e-CF')
@section('content')
@php
    $isLaser = $templateSettings['paper_size'] === 'LASER_80MM';
    $documentLabel = \App\Models\Invoice::DGII_ECF_TYPES[$invoice->document_type] ?? [
        'B04' => 'Nota de crédito (Contingencia)',
        'B01' => 'Factura de crédito fiscal',
        'B02' => 'Factura de consumo',
        'B14' => 'Regímenes especiales',
        'B15' => 'Factura gubernamental',
    ][$invoice->document_type] ?? 'Comprobante Fiscal Electrónico';
    $company = $invoice->company;
    $ecfDoc = $invoice->ecfDocument;
    $ecfProviderLabel = config('services.zarelafact.provider') === 'zarelafact' ? 'ZarelaFact' : 'MSeller';
    $isContingency = (bool) ($invoice->is_contingency || $ecfDoc?->is_contingency);
    $modificationLabels = [
        1 => '1 · Anula el NCF modificado',
        2 => '2 · Corrige texto del comprobante modificado',
        3 => '3 · Corrige montos del NCF modificado',
        4 => '4 · Reemplazo de NCF emitido en contingencia',
        5 => '5 · Referencia Factura Consumo Electrónica',
    ];
@endphp

<div class="invoice-actions mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
    <div>
        <a href="{{ route('invoice-control.index') }}" class="text-sm font-bold text-blue-700">← Volver a Control de facturas</a>
        <h1 class="mt-2 text-3xl font-black">{{ $invoice->ncf }}</h1>
        <p class="mt-1 text-sm text-slate-500">Representación Impresa Oficial DGII · <b>{{ $templateSettings['name'] }}</b> ({{ $isLaser ? 'Recibo 80 mm' : $templateSettings['paper_size'] }})</p>
    </div>
    <button type="button" data-print-page class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Imprimir Representación Impresa</button>
</div>

@if(session('status'))
    <div class="invoice-actions mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>
@endif

<article id="invoice-document" class="invoice-document {{ $isLaser ? 'invoice-document-80mm' : 'invoice-document-sheet' }} mx-auto overflow-hidden border border-slate-300 bg-white shadow-xl">
    @if($isLaser)
        <header class="invoice-laser-header p-5 text-center">
            @if($company->logo_path)<img src="{{ route('company.logo') }}" class="mx-auto mb-3 h-14 max-w-28 object-contain" alt="Logo">@endif
            <h2 class="text-xl font-black">{{ $company->trade_name ?: $company->legal_name }}</h2>
            <p class="mt-1 text-xs">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
            @if($company->address)<p class="text-xs">{{ $company->address }}</p>@endif
            @if($company->phone)<p class="text-xs">Tel. {{ $company->phone }}</p>@endif
        </header>
        <div class="border-b border-slate-300 px-5 py-4 text-center">
            <p class="font-black">{{ $documentLabel }}</p>
            <p class="invoice-ncf mt-2 rounded-lg px-2 py-2 text-base font-black">e-NCF: {{ $invoice->ncf }}</p>
        </div>
    @else
        <header class="invoice-sheet-header flex items-start justify-between gap-6 p-7 text-white">
            <div class="flex items-start gap-4">
                @if($company->logo_path)<span class="rounded-xl bg-white p-2"><img src="{{ route('company.logo') }}" class="h-14 max-w-28 object-contain" alt="Logo"></span>@endif
                <div>
                    <p class="text-2xl font-black">{{ $company->trade_name ?: $company->legal_name }}</p>
                    <p class="mt-1 text-xs opacity-85">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
                    @if($company->address)<p class="text-xs opacity-85">{{ $company->address }}</p>@endif
                    @if($company->phone)<p class="text-xs opacity-85">Tel. {{ $company->phone }}</p>@endif
                </div>
            </div>
            <div class="text-right">
                <p class="text-lg font-black">{{ $documentLabel }}</p>
                <p class="mt-2 rounded-lg bg-white/15 px-3 py-2 font-black">{{ $invoice->ncf }}</p>
                <p class="mt-2 text-xs">{{ $invoice->issued_at->format('d/m/Y H:i:s') }}</p>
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
            @if($invoice->referencedInvoice)
                <div class="{{ $isLaser ? '' : 'sm:col-span-2' }} mt-1 rounded-lg bg-slate-50 p-2.5 text-xs">
                    <b>NCF Modificado:</b> {{ $invoice->referencedInvoice->ncf }} ({{ $invoice->referencedInvoice->issued_at->format('d/m/Y') }})
                    @if($invoice->modification_code) · <b>Código:</b> {{ $modificationLabels[$invoice->modification_code] ?? $invoice->modification_code }}@endif
                    @if($invoice->modification_reason)<br><b>Razón:</b> {{ $invoice->modification_reason }}@endif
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
            <div class="mt-4 rounded-xl p-3 text-sm {{ in_array($ecfDoc->status, ['rejected', 'error'], true) ? 'bg-red-50 text-red-800' : 'bg-blue-50 text-blue-800' }}">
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

        <footer class="mt-6 flex items-end justify-between gap-4 border-t border-slate-300 pt-4 text-center text-xs">
            <div class="flex-1">
                <p class="font-bold">{{ $templateSettings['footer_text'] }}</p>
                @if($ecfDoc?->security_code)
                    <p class="mt-1 font-mono font-bold text-slate-800">Código de Seguridad: {{ $ecfDoc->security_code }}@if($ecfDoc->signed_date) · Firma: {{ $ecfDoc->signed_date }}@endif</p>
                @endif
                <p class="mt-1 text-slate-500">Emitido por {{ $invoice->issuer?->name ?? 'Administración' }}</p>
            </div>
            @if($templateSettings['show_qr'] && $qrDataUri)
                <div>
                    <img class="invoice-qr mx-auto h-20 w-20" src="{{ $qrDataUri }}" alt="QR DGII">
                    <p class="mt-1 text-[9px] text-slate-500">{{ $ecfDoc?->qr_url ? 'Consulta oficial DGII' : 'Verificar comprobante' }}</p>
                </div>
            @endif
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
        #sidebar, #sidebar-overlay, body > div.min-h-screen > div > header, .invoice-actions { display:none !important; }
        body > div.min-h-screen > div { height:auto !important; overflow:visible !important; }
        main { max-width:none !important; padding:0 !important; }
        .invoice-document { border:0 !important; border-radius:0 !important; box-shadow:none !important; margin:0 auto !important; }
        .invoice-document-80mm { width:80mm !important; max-width:80mm !important; }
        .invoice-ncf, .invoice-document [class*="bg-"] { background:#fff !important; color:#111 !important; }
    }
    @if($isLaser)
    @page { size:80mm auto; margin:0; }
    @elseif($templateSettings['paper_size']==='LETTER')
    @page { size:Letter; margin:12mm; }
    @else
    @page { size:A4; margin:12mm; }
    @endif
</style>
@endsection
