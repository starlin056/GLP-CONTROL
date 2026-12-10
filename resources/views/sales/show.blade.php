@extends('layouts.app')
@section('title', $sale->sale_number.' · GLP Control')
@section('heading', 'Comprobante de venta')
@section('content')
@php
    $invoiceService = app(\App\Services\InvoiceService::class);
    $invoice = $sale->invoice;
    $isLaser = $templateSettings['paper_size'] === 'LASER_80MM';
    $documentLabel = $documentLabel ?? ($invoice ? $invoiceService->documentLabel($invoice) : 'Comprobante de venta');
    $ncfPrefix = $ncfPrefix ?? ($invoice ? $invoiceService->ncfPrefix($invoice) : 'e-NCF');
    $expirationDate = $expirationDate ?? ($invoice ? $invoiceService->formattedFiscalExpirationDate($invoice) : null);
    $company = $sale->station->company;
    $ecfDoc = $invoice?->ecfDocument;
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
    } elseif ($invoice?->issued_at) {
        $formattedSigned = $invoice->issued_at->format('d-m-Y H:i:s');
    }
    $secCode = $ecfDoc?->security_code ?: '—';
@endphp

<div class="invoice-actions mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><a href="{{ route('sales.index') }}" class="text-sm font-bold text-blue-700">← Volver al punto de venta</a><h1 class="mt-2 text-3xl font-black">{{ $sale->sale_number }}</h1><p class="mt-1 text-sm text-slate-500">Plantilla aplicada: <b>{{ $templateSettings['name'] }}</b> · {{ $isLaser ? 'Recibo láser 80 mm' : $templateSettings['paper_size'] }} @if($invoice?->emailed_at)<span class="ml-2 inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800">✓ Enviada a {{ $invoice->emailed_to }} ({{ $invoice->emailed_at->format('d/m H:i') }})</span>@endif</p></div><div class="flex flex-wrap items-start gap-2">@if($invoice && ($ecfDoc?->signed_date || $ecfDoc?->internal_track_id) && auth()->user()?->can('invoice_control.authorize'))<a href="{{ route('invoice-control.index', ['ref_invoice' => $invoice->id]) }}" class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-bold text-amber-900">Emitir Nota de Crédito E34</a>@endif @if($invoice)<a href="{{ route('invoices.pdf', $invoice) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-bold text-slate-800 hover:bg-slate-50">Descargar PDF (RI A4)</a><details class="relative"><summary class="cursor-pointer list-none rounded-xl border border-blue-300 bg-blue-50 px-4 py-3 text-sm font-bold text-blue-900 hover:bg-blue-100">✉️ {{ $invoice->emailed_at ? 'Reenviar correo' : 'Enviar por correo' }}</summary><form method="post" action="{{ route('invoices.email', $invoice) }}" class="mt-2 flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-lg">@csrf <input type="email" name="email" value="{{ old('email', $invoice->emailed_to ?: ($invoice->customer_email ?: $sale->customer?->email)) }}" placeholder="correo@cliente.com" required class="w-60 rounded-xl border-slate-300 px-3 py-2 text-xs"><button type="submit" class="rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-blue-700">Enviar PDF</button></form></details>@endif<button type="button" data-print-page class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Imprimir comprobante</button></div></div>
@if(session('status'))<div class="invoice-actions mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="invoice-actions mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif

    <article id="invoice-document" class="invoice-document {{ $isLaser ? 'invoice-document-80mm' : 'invoice-document-sheet' }} mx-auto overflow-hidden border border-slate-300 bg-white shadow-xl">
    @if($isLaser)
        <header class="invoice-laser-header p-4 text-center">
            @if($company->logo_path)<img src="{{ route('company.logo') }}" class="mx-auto mb-2.5 h-12 max-w-28 object-contain" alt="Logo de {{ $company->legal_name }}">@endif
            <h2 class="text-lg font-black uppercase leading-tight">{{ $company->legal_name }}</h2>
            @if($company->trade_name && $company->trade_name !== $company->legal_name)
                <p class="mt-0.5 text-[11px] font-bold uppercase text-slate-600">{{ $company->trade_name }}</p>
            @endif
            <p class="mt-1 text-xs font-semibold">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
            @if($company->address || $sale->station->address)<p class="text-[11px]">{{ $company->address ?: $sale->station->address }}</p>@endif
            @if($company->phone)<p class="text-[11px]">Tel. {{ $company->phone }}</p>@endif
        </header>
        <div class="border-b border-slate-300 px-4 py-3 text-center">
            <p class="text-sm font-black leading-snug">{{ $documentLabel }}</p>
            <div class="invoice-ncf mt-2 rounded-lg px-2 py-2">
                <p class="text-sm font-black tracking-wide">{{ $ncfPrefix }}: {{ $invoice?->ncf }}</p>
                @if($expirationDate)
                    <p class="mt-0.5 text-[11px] font-bold">Fecha Vencimiento: {{ $expirationDate }}</p>
                @endif
            </div>
            @if($sale->status==='voided')<p class="mt-2 font-black text-red-700">*** DOCUMENTO ANULADO ***</p>@endif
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
                    <p class="text-xs opacity-85">{{ $company->address ?: $sale->station->address }}</p>
                    @if($company->phone)<p class="text-xs opacity-85">Tel. {{ $company->phone }}</p>@endif
                </div>
            </div>
            <div class="text-right">
                <p class="text-lg font-black">{{ $documentLabel }}</p>
                <div class="mt-2 rounded-lg bg-white/15 px-3 py-2 text-right">
                    <p class="font-black">{{ $ncfPrefix }}: {{ $invoice?->ncf }}</p>
                    @if($expirationDate)
                        <p class="mt-0.5 text-xs font-semibold opacity-95">Fecha Vencimiento: {{ $expirationDate }}</p>
                    @endif
                </div>
                <p class="mt-2 text-xs">Emisión: {{ ($invoice?->issued_at ?? $sale->sold_at)->format('d/m/Y H:i:s') }}</p>
            </div>
        </header>
        @if($sale->status==='voided')<div class="border-b border-red-300 bg-red-50 px-6 py-3 text-center font-black text-red-700">DOCUMENTO ANULADO</div>@endif
    @endif

    <div class="{{ $isLaser ? 'p-4 text-[12px]' : 'p-7' }}">
        <section class="invoice-meta grid gap-1.5 border-b border-slate-300 pb-3.5 {{ $isLaser ? '' : 'sm:grid-cols-2' }}">
            <div><b>Factura:</b> {{ $sale->sale_number }}</div><div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>Fecha Emisión:</b> {{ ($invoice?->issued_at ?? $sale->sold_at)->format('d/m/Y H:i:s') }}</div>
            <div><b>Cliente:</b> {{ $sale->customer_name }}@if($sale->customer_trade_name)<span class="block text-xs text-slate-500">{{ $sale->customer_trade_name }}</span>@endif @if($sale->customer_address)<span class="block text-xs text-slate-500">{{ $sale->customer_address }}</span>@endif</div><div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>RNC/Cédula:</b> {{ $sale->customer_tax_id ?: '—' }}@if($sale->customer_tax_status)<span class="block text-xs text-emerald-700">{{ $sale->customer_tax_status }} · verificado</span>@endif</div>
            <div><b>Turno:</b> {{ $sale->shift->shift_number }}</div><div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>Manguera:</b> {{ $sale->dispenser->code }} · {{ $sale->operator?->name }}</div>
        </section>

        <div class="mt-4 overflow-hidden"><table class="w-full"><thead><tr class="invoice-table-head border-b-2 text-left"><th class="py-2">Descripción</th><th class="py-2 text-center">Galones</th><th class="py-2 text-right">Precio</th><th class="py-2 text-right">Total</th></tr></thead><tbody><tr class="border-b border-slate-200"><td class="py-3 font-bold">GLP</td><td class="py-3 text-center">{{ number_format((float)$sale->gallons,4) }}</td><td class="py-3 text-right">{{ number_format((float)$sale->unit_price,4) }}</td><td class="py-3 text-right font-bold">{{ number_format((float)$sale->total,2) }}</td></tr></tbody></table></div>

        <div class="mt-4 ml-auto max-w-xs space-y-1 text-right">
            @if($templateSettings['show_tax_breakdown'])<div class="flex justify-between gap-6"><span>Subtotal:</span><b>RD$ {{ number_format((float)$sale->subtotal,2) }}</b></div><div class="flex justify-between gap-6"><span>Impuestos ({{ number_format((float)$sale->tax_rate,2) }}%):</span><b>RD$ {{ number_format((float)$sale->tax,2) }}</b></div>@endif
            <div class="invoice-total mt-2 flex justify-between gap-6 border-t-2 pt-2 text-lg font-black"><span>TOTAL:</span><span>RD$ {{ number_format((float)$sale->total,2) }}</span></div>
        </div>

        <section class="mt-4 border-t border-slate-300 pt-3.5"><p><b>Pago:</b> {{ ['cash'=>'EFECTIVO','card'=>'TARJETA','transfer'=>'TRANSFERENCIA','bonogas'=>'BONOGAS','cheque'=>'CHEQUE','credit'=>'CRÉDITO'][$sale->payment_method] ?? $sale->payment_method }}</p>@if($sale->payment_reference)<p><b>Código del pago:</b> {{ $sale->payment_reference }}</p>@endif @if($sale->payment_method==='cash')<p>Recibido: RD$ {{ number_format((float)$sale->amount_received,2) }} · Cambio: RD$ {{ number_format((float)$sale->change_due,2) }}</p>@endif @if($sale->payment_method==='credit')<p>Condición: factura a crédito {{ $invoice?->ncf }}.</p>@endif</section>
        @php
            $ecfProviderLabel = config('services.zarelafact.provider') === 'zarelafact' ? 'ZarelaFact' : ($company->ecfEngineLabel() ?: 'Motor e-CF');
            $isContingency = (bool) ($invoice?->is_contingency || $ecfDoc?->is_contingency);
        @endphp
        @if($isContingency)
            <div class="mt-3 rounded-xl border border-amber-400 bg-amber-50 p-3 text-xs font-bold text-amber-950">
                COMPROBANTE EMITIDO EN CONTINGENCIA (Decreto 587-24 / Norma 01-2020) — Pendiente de validación definitiva en DGII.
            </div>
        @endif
        @if($ecfDoc)
            @php($diagMsg = $ecfDoc->diagnosticMessage())
            <div class="no-print mt-3 rounded-xl border p-3 text-sm {{ in_array($ecfDoc->status, ['rejected', 'error'], true) ? 'border-red-200 bg-red-50 text-red-900' : (in_array($ecfDoc->status, ['accepted', 'accepted_conditional'], true) ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-blue-200 bg-blue-50 text-blue-900') }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <b>e-CF ({{ $ecfProviderLabel }}):</b> {{ strtoupper($ecfDoc->status) }}@if($ecfDoc->mseller_status) ({{ $ecfDoc->mseller_status }})@endif @if($ecfDoc->environment)<span class="ml-1 rounded bg-white/70 px-1.5 py-0.5 text-[11px] font-bold">{{ $ecfDoc->environment }}</span>@endif @if($ecfDoc->internal_track_id) · Seguimiento <span class="font-mono text-xs">{{ $ecfDoc->internal_track_id }}</span>@endif
                    </div>
                    <form method="POST" action="{{ route('sales.sync-ecf', $sale) }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-current/25 bg-white/80 px-2.5 py-1 text-xs font-bold hover:bg-white">🔄 Consultar Estado DGII</button>
                    </form>
                </div>
                @if($ecfDoc->dgii_track_id || $ecfDoc->security_code || $ecfDoc->signed_date)
                    <div class="mt-1.5 border-t border-current/15 pt-1.5 text-xs">
                        @if($ecfDoc->dgii_track_id)<span class="mr-3"><b>Track ID DGII:</b> <span class="font-mono">{{ $ecfDoc->dgii_track_id }}</span></span>@endif
                        @if($ecfDoc->security_code)<span class="mr-3"><b>Código de Seguridad:</b> {{ $ecfDoc->security_code }}</span>@endif
                        @if($ecfDoc->signed_date)<span><b>Fecha Firma:</b> {{ $ecfDoc->signed_date }}</span>@endif
                    </div>
                @endif
                @if($diagMsg)
                    <p class="mt-1.5 rounded-lg bg-white/70 px-2.5 py-1.5 text-xs font-semibold">{{ in_array($ecfDoc->status, ['rejected', 'error'], true) ? 'Motivo DGII: ' : 'Diagnóstico: ' }}{{ $diagMsg }}</p>
                @endif
            </div>
        @endif

        <footer class="mt-5 border-t border-slate-300 pt-4 text-xs">
            <div class="{{ $isLaser ? 'space-y-3 text-center' : 'flex flex-wrap items-end justify-between gap-6' }}">
                <div class="{{ $isLaser ? '' : 'flex-1' }}">
                    <p class="font-bold">{{ $templateSettings['footer_text'] }}</p>
                    <p class="mt-1 text-slate-600">Documento emitido por {{ $sale->cashier->name }}</p>
                    <p class="text-[10px] text-slate-500">Representación Impresa oficial conforme a Ley 32-23 DGII.</p>
                </div>
                @if($templateSettings['show_qr'] && $qrDataUri)
                    <div class="{{ $isLaser ? 'mx-auto' : 'ml-auto' }} text-center">
                        <div class="inline-block rounded bg-white p-1">
                            <img class="invoice-qr mx-auto {{ $isLaser ? 'h-32 w-32' : 'h-28 w-28' }} object-contain" src="{{ $qrDataUri }}" alt="Timbre Digital QR DGII">
                        </div>
                        <p class="mt-1 font-mono text-[10px] font-bold text-slate-900">Código de Seguridad: {{ $secCode }}</p>
                        @if($ecfDoc?->signed_date || $ecfDoc?->sent_at)
                            <p class="font-mono text-[10px] text-slate-800">Fecha Firma: {{ $formattedSigned }}</p>
                        @endif
                        <p class="mt-0.5 text-[9px] text-slate-500">{{ $ecfDoc?->qr_url ? 'Consulta oficial DGII' : 'Verificar comprobante' }}</p>
                    </div>
                @endif
            </div>
        </footer>

        @if($sale->status==='voided')<div class="mt-5 border border-red-300 bg-red-50 p-3 text-center font-bold text-red-800">Motivo de anulación: {{ $sale->void_reason }}<br>{{ $sale->voided_at?->format('d/m/Y H:i') }}</div>@endif
    </div>
</article>

@if($sale->payment_method === 'credit' && $sale->invoice?->receivable)
    @php($creditAccount = $sale->invoice->receivable)
    <section class="invoice-actions mx-auto mt-6 max-w-4xl rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Cuenta por cobrar de esta factura</p>
        <h2 class="mt-1 text-xl font-black">{{ $sale->invoice->ncf }} · {{ $sale->sale_number }}</h2>
        <p class="mt-2 text-sm text-slate-500">Los cobros quedan aplicados a este comprobante emitido a crédito.</p>
        <p class="mt-4 text-2xl font-black">Saldo RD$ {{ number_format((float) $creditAccount->movements->sum('amount'), 2) }}</p>
        <ul class="mt-4 space-y-2 text-sm">
            @forelse($creditAccount->allocations as $allocation)
                @if($allocation->receipt)
                    <li class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                        <span>{{ $allocation->receipt->number }} · {{ $allocation->receipt->received_at?->format('d/m/Y H:i') }} · {{ ['cash'=>'Efectivo','card'=>'Tarjeta','transfer'=>'Transferencia','bonogas'=>'BONOGAS','cheque'=>'Cheque'][$allocation->receipt->payment_method] ?? $allocation->receipt->payment_method }}</span>
                        <b>RD$ {{ number_format((float) $allocation->amount, 2) }}</b>
                    </li>
                @endif
            @empty
                <li class="text-slate-500">Todavía no hay cobros aplicados a esta factura.</li>
            @endforelse
        </ul>
        <a class="mt-4 inline-flex rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white" href="{{ route('receivables.show', $creditAccount) }}">Ver cuenta por cobrar</a>
    </section>
@endif

@if($sale->status==='completed' && $sale->shift->status==='open')
<section class="void-panel mx-auto mt-6 max-w-4xl overflow-hidden rounded-3xl border border-red-200 bg-white shadow-sm">
    <div class="border-b border-red-200 bg-red-50 p-6"><p class="text-xs font-bold uppercase tracking-widest text-red-700">Operación protegida</p><h2 class="mt-1 text-xl font-black text-red-950">Solicitar o autorizar anulación</h2><p class="mt-2 text-sm text-red-800">La factura no se anula hasta validar la contraseña de un propietario o administrador activo. Las credenciales nunca se guardan.</p></div>
    @if($pendingVoidRequest)<div class="border-b border-amber-200 bg-amber-50 p-5 text-sm text-amber-900"><b>Solicitud pendiente #{{ $pendingVoidRequest->id }}</b> · Solicitada por {{ $pendingVoidRequest->requester->name }} el {{ $pendingVoidRequest->requested_at->format('d/m/Y H:i') }}.<br><span class="text-amber-800">Motivo: {{ $pendingVoidRequest->reason }}</span></div>@endif
    <div class="grid gap-0 lg:grid-cols-2">
        <form method="post" action="{{ route('sales.void',$sale) }}" class="space-y-4 border-b border-slate-200 p-6 lg:border-r lg:border-b-0" autocomplete="off">@csrf
            <div><h3 class="font-black text-slate-900">Autorizar y anular ahora</h3><p class="mt-1 text-sm text-slate-500">El administrador puede escribir sus credenciales directamente en este equipo.</p></div>
            <label>Motivo obligatorio<textarea name="void_reason" rows="3" minlength="10" maxlength="255" placeholder="Ej. Factura duplicada confirmada por el supervisor" required>{{ old('void_reason', $pendingVoidRequest?->reason) }}</textarea></label>
            @cannot('sales.void_authorize')<label>Correo del administrador<input name="admin_email" type="email" value="{{ old('admin_email') }}" placeholder="Ej. administrador@empresa.com" autocomplete="off" required></label>@else<div class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800">Autoriza: <b>{{ auth()->user()->name }}</b> · {{ auth()->user()->role_label }}</div>@endcannot
            <label>Contraseña administrativa<input name="admin_password" type="password" maxlength="255" placeholder="El administrador debe escribir su contraseña" autocomplete="new-password" required></label>
            <button class="w-full rounded-xl bg-red-700 px-5 py-3.5 font-black text-white hover:bg-red-800">Validar contraseña y anular</button>
        </form>
        <div class="p-6"><h3 class="font-black text-slate-900">Aprobación desde Control de facturas</h3><p class="mt-1 text-sm text-slate-500">El usuario envía la solicitud y el administrador la revisa en el módulo independiente Control de facturas.</p>
            @if($pendingVoidRequest)
                <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5"><p class="font-bold text-amber-900">Esperando autorización administrativa</p><p class="mt-1 text-sm text-amber-800">La factura continúa válida y no se ha modificado el inventario ni la caja.</p><a href="{{ route('invoice-control.index') }}" class="mt-4 inline-block rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-bold text-white">Ir a Control de facturas →</a></div>
            @else
                <form method="post" action="{{ route('sales.void-request',$sale) }}" class="mt-5 space-y-4">@csrf<label>Motivo de la solicitud<textarea name="void_reason" rows="4" minlength="10" maxlength="255" placeholder="Ej. Cobro duplicado detectado por el cajero" required>{{ old('void_reason') }}</textarea></label><button class="w-full rounded-xl bg-slate-900 px-5 py-3.5 font-bold text-white">Enviar solicitud al administrador</button></form>
            @endif
        </div>
    </div>
</section>
@endif

<style nonce="{{ $cspNonce ?? '' }}">
    .invoice-document { font-family: Arial, sans-serif; color:#111827; --invoice-primary:{{ $templateSettings['primary_color'] }}; --invoice-accent:{{ $templateSettings['accent_color'] }}; }
    .invoice-meta .text-emerald-700 { display:none !important; }
    .invoice-document-sheet { width:100%; max-width:850px; border-radius:1.5rem; }
    .invoice-document-80mm { width:80mm; max-width:100%; border-radius:.75rem; line-height:1.35; }
    .invoice-sheet-header { background:var(--invoice-primary); }
    .invoice-laser-header { border-bottom:3px solid var(--invoice-primary); color:var(--invoice-primary); }
    .invoice-ncf { color:var(--invoice-primary); border:1px solid var(--invoice-accent); background:transparent; }
    .invoice-table-head, .invoice-total { border-color:var(--invoice-accent); color:var(--invoice-primary); }
    @media print {
        html, body { height:auto !important; overflow:visible !important; background:#fff !important; }
        body > div.min-h-screen { display:block !important; height:auto !important; min-height:0 !important; overflow:visible !important; }
        #sidebar, #sidebar-overlay, body > div.min-h-screen > div > header, .invoice-actions, .void-panel, .no-print { display:none !important; }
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
