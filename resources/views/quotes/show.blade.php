@extends('layouts.app')
@section('title', $quote->number)
@section('heading', 'Cotización')
@section('content')
@php
    $statuses = ['draft' => 'Borrador', 'issued' => 'Emitida', 'sent' => 'Enviada', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'cancelled' => 'Cancelada', 'converted' => 'Convertida', 'expired' => 'Vencida'];
    $isLaser = $templateSettings['paper_size'] === 'LASER_80MM';
    $company = $quote->company;
    $customerName = $quote->customer->legal_name ?? 'Consumidor final';
@endphp
<div class="quote-actions mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
    <div>
        <a class="text-sm font-bold text-blue-700" href="{{ route('quotes.index') }}">Volver a cotizaciones</a>
        <h1 class="mt-2 text-3xl font-black">{{ $quote->number }}</h1>
        <p class="mt-1 text-sm text-slate-500">Plantilla aplicada: <b>{{ $templateSettings['name'] }}</b> · {{ $isLaser ? 'Recibo láser 80 mm' : $templateSettings['paper_size'] }} · {{ $statuses[$quote->status] ?? $quote->status }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-bold" href="{{ route('quotes.pdf', $quote) }}">Descargar PDF</a>
        <button type="button" data-print-page class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Imprimir</button>
    </div>
</div>
@if(session('status'))<div class="quote-actions mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="quote-actions mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif

<article id="quote-document" class="invoice-document {{ $isLaser ? 'invoice-document-80mm' : 'invoice-document-sheet' }} mx-auto overflow-hidden border border-slate-300 bg-white shadow-xl">
    @if($isLaser)
        <header class="invoice-laser-header p-5 text-center">
            @if($company->logo_path)<img src="{{ route('company.logo') }}" class="mx-auto mb-3 h-14 max-w-28 object-contain" alt="Logo de {{ $company->trade_name ?: $company->legal_name }}">@endif
            <h2 class="text-xl font-black">{{ $company->trade_name ?: $company->legal_name }}</h2>
            <p class="mt-1 text-xs">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
            @if($company->address)<p class="text-xs">{{ $company->address }}</p>@endif
            @if($company->phone)<p class="text-xs">Tel. {{ $company->phone }}</p>@endif
        </header>
        <div class="border-b border-slate-300 px-5 py-4 text-center">
            <p class="font-black">Cotización</p>
            <p class="invoice-ncf mt-2 rounded-lg px-2 py-2 text-base font-black">{{ $quote->number }}</p>
        </div>
    @else
        <header class="invoice-sheet-header flex items-start justify-between gap-6 p-7 text-white">
            <div class="flex items-start gap-4">
                @if($company->logo_path)<span class="rounded-xl bg-white p-2"><img src="{{ route('company.logo') }}" class="h-14 max-w-28 object-contain" alt="Logo"></span>@endif
                <div>
                    <p class="text-2xl font-black">{{ $company->trade_name ?: $company->legal_name }}</p>
                    <p class="mt-1 text-xs opacity-85">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
                    <p class="text-xs opacity-85">{{ $company->address ?: $quote->station?->address }}</p>
                    @if($company->phone)<p class="text-xs opacity-85">Tel. {{ $company->phone }}</p>@endif
                </div>
            </div>
            <div class="text-right">
                <p class="text-lg font-black">Cotización</p>
                <p class="mt-2 rounded-lg bg-white/15 px-3 py-2 font-black">{{ $quote->number }}</p>
                <p class="mt-2 text-xs">{{ ($quote->issued_on ?? $quote->created_at)?->format('d/m/Y') }}</p>
            </div>
        </header>
    @endif
    <div class="{{ $isLaser ? 'p-5 text-[12px]' : 'p-7' }}">
        <section class="invoice-meta grid gap-2 border-b border-slate-300 pb-4 {{ $isLaser ? '' : 'sm:grid-cols-2' }}">
            <div><b>Cliente:</b> {{ $customerName }}</div>
            <div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>RNC/Cédula:</b> {{ $quote->customer?->tax_id ?: '—' }}</div>
            <div><b>Vigencia:</b> {{ $quote->valid_until?->format('d/m/Y') ?: 'Sin fecha' }}</div>
            <div class="{{ $isLaser ? '' : 'sm:text-right' }}"><b>Condición:</b> {{ $quote->payment_terms === 'credit' ? 'Crédito'.($quote->credit_days ? ' · '.$quote->credit_days.' días' : '') : 'Contado' }}</div>
        </section>
        <div class="mt-4 overflow-hidden">
            <table class="w-full">
                <thead><tr class="invoice-table-head border-b-2 text-left"><th class="py-2">Descripción</th><th class="py-2 text-center">Cantidad</th><th class="py-2 text-right">Precio</th><th class="py-2 text-right">Total</th></tr></thead>
                <tbody>
                    @foreach($quote->items as $item)
                        <tr class="border-b border-slate-200">
                            <td class="py-4 font-bold">{{ $item->description }}</td>
                            <td class="py-4 text-center">{{ number_format((float) $item->quantity, 4) }} {{ $item->unit }}</td>
                            <td class="py-4 text-right">{{ number_format((float) $item->unit_price, 4) }}</td>
                            <td class="py-4 text-right font-bold">{{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-5 ml-auto max-w-xs space-y-1 text-right">
            @if($templateSettings['show_tax_breakdown'])
                <div class="flex justify-between gap-6"><span>Subtotal:</span><b>RD$ {{ number_format((float) $quote->subtotal, 2) }}</b></div>
                @if((float) $quote->discount_total > 0)<div class="flex justify-between gap-6"><span>Descuento:</span><b>RD$ {{ number_format((float) $quote->discount_total, 2) }}</b></div>@endif
                <div class="flex justify-between gap-6"><span>ITBIS ({{ number_format((float) ($quote->items->first()->tax_rate ?? 0), 2) }}%):</span><b>RD$ {{ number_format((float) $quote->tax_total, 2) }}</b></div>
            @endif
            <div class="invoice-total mt-2 flex justify-between gap-6 border-t-2 pt-2 text-lg font-black"><span>TOTAL:</span><span>RD$ {{ number_format((float) $quote->total, 2) }}</span></div>
        </div>
        @if($quote->notes)<p class="mt-5 text-sm"><b>Notas:</b> {{ $quote->notes }}</p>@endif
        <footer class="mt-6 border-t border-slate-300 pt-4 text-center text-xs">
            <p class="font-bold">{{ $templateSettings['footer_text'] }}</p>
            <p class="mt-1 text-slate-500">Documento de cotización. No sustituye un comprobante fiscal.</p>
        </footer>
    </div>
</article>

<section class="quote-actions mx-auto mt-6 max-w-4xl rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap gap-2">
        @if($quote->status === 'draft')
            @can('quotes.update')<a class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold" href="{{ route('quotes.edit', $quote) }}">Editar</a>@endcan
            @can('quotes.issue')<form method="post" action="{{ route('quotes.transition', $quote) }}">@csrf<input type="hidden" name="to" value="issued"><button class="rounded-xl bg-blue-600 px-3 py-2 text-sm font-bold text-white">Emitir</button></form>@endcan
        @endif
        @if($quote->status === 'issued')
            @can('quotes.issue')<form method="post" action="{{ route('quotes.transition', $quote) }}">@csrf<input type="hidden" name="to" value="sent"><button class="rounded-xl bg-blue-600 px-3 py-2 text-sm font-bold text-white">Marcar enviada</button></form>@endcan
        @endif
        @if($quote->status === 'sent')
            @can('quotes.approve')
                <form method="post" action="{{ route('quotes.transition', $quote) }}">@csrf<input type="hidden" name="to" value="approved"><button class="rounded-xl bg-emerald-600 px-3 py-2 text-sm font-bold text-white">Aprobar</button></form>
                <form method="post" action="{{ route('quotes.transition', $quote) }}">@csrf<input type="hidden" name="to" value="rejected"><button class="rounded-xl bg-slate-200 px-3 py-2 text-sm font-bold">Rechazar</button></form>
            @endcan
        @endif
        @can('quotes.create')<form method="post" action="{{ route('quotes.duplicate', $quote) }}">@csrf<button class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold">Duplicar</button></form>@endcan
        @if(! in_array($quote->status, ['converted', 'cancelled', 'rejected', 'expired'], true))
            @can('quotes.cancel')<form method="post" action="{{ route('quotes.transition', $quote) }}">@csrf<input type="hidden" name="to" value="cancelled"><button class="rounded-xl border border-red-200 px-3 py-2 text-sm font-bold text-red-700">Cancelar</button></form>@endcan
        @endif
    </div>
    @if($quote->status === 'approved')
        @can('quotes.convert')
        <form method="post" action="{{ route('quotes.convert', $quote) }}" class="mt-6 grid gap-3 rounded-2xl bg-slate-50 p-4 md:grid-cols-3">
            @csrf
            <label class="text-sm font-semibold">Comprobante<select name="document_type" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm"><option value="E32">E32</option><option value="E31">E31</option><option value="E45">E45</option><option value="B15">B15</option></select></label>
            @if($quote->items->contains(fn ($item) => $item->item_type === 'fuel'))
                <label class="text-sm font-semibold">Turno<select name="cash_shift_id" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">@foreach($shifts as $shift)<option value="{{ $shift->id }}">{{ $shift->shift_number }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold">Dispensador<select name="dispenser_id" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">@foreach($dispensers as $dispenser)<option value="{{ $dispenser->id }}">{{ $dispenser->code }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold">Operador<select name="operator_id" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">@foreach($operators as $operator)<option value="{{ $operator->id }}">{{ $operator->name }}</option>@endforeach</select></label>
            @endif
            <label class="text-sm font-semibold">Cobro<select name="payment_method" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm"><option value="cash">Efectivo</option><option value="card">Tarjeta</option><option value="transfer">Transferencia</option></select></label>
            <div class="md:col-span-3"><button class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Convertir en factura</button></div>
        </form>
        @endcan
    @endif
    @if($quote->invoice)<p class="mt-4 text-sm font-semibold">Factura {{ $quote->invoice->ncf }}</p>@endif
    <ol class="mt-6 space-y-1 text-xs text-slate-500">@foreach($quote->histories as $history)<li>{{ $history->created_at?->format('d/m/Y H:i') }} · {{ $statuses[$history->from_status] ?? ($history->from_status ?: 'Inicio') }} → {{ $statuses[$history->to_status] ?? $history->to_status }} · {{ $history->user->name ?? 'Sistema' }}</li>@endforeach</ol>
</section>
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
        #sidebar, #sidebar-overlay, body > div.min-h-screen > div > header, .quote-actions { display:none !important; }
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
