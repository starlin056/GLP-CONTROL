@extends(($printOnly ?? false) ? 'layouts.print' : 'layouts.app')

@section('title', 'Cierre '.$shift->shift_number.' · GLP Control')
@section('heading', 'Detalle del cierre de caja')

@section('content')
@php
    $company = $shift->station->company;
    $isLaser = $templateSettings['paper_size'] === 'LASER_80MM';
    $statusLabels = ['open' => 'Turno abierto', 'pending_approval' => 'Pendiente de aprobación', 'closed' => 'Cierre aprobado'];
    $salePaymentLabels = ['cash'=>'EFECTIVO','card'=>'TARJETA','transfer'=>'TRANSFERENCIA','bonogas'=>'BONOGAS','cheque'=>'CHEQUE'];
@endphp

<section class="no-print mb-6 rounded-2xl border border-blue-100 bg-blue-50 p-5"><div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-700">Resumen ejecutivo</p><h2 class="mt-1 text-lg font-black text-slate-900">Resultado completo del turno</h2><p class="mt-1 text-sm text-slate-600">Incluye efectivo, tarjeta, bonogas, transferencias y cheques.</p></div><span class="rounded-full bg-white px-3 py-1 text-xs font-black text-blue-700">{{ $summary['sales_count'] }} ventas</span></div><div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><div class="rounded-xl bg-white p-4"><p class="text-xs font-bold uppercase text-slate-500">Total vendido</p><p class="mt-1 text-lg font-black">RD$ {{ number_format($summary['sales_total'],2) }}</p></div><div class="rounded-xl bg-white p-4"><p class="text-xs font-bold uppercase text-slate-500">Galones</p><p class="mt-1 text-lg font-black">{{ number_format($summary['gallons'],4) }}</p></div><div class="rounded-xl bg-white p-4"><p class="text-xs font-bold uppercase text-slate-500">Total verificado</p><p class="mt-1 text-lg font-black">{{ $summary['counted_reconciliation_total'] !== null ? 'RD$ '.number_format($summary['counted_reconciliation_total'],2) : 'Pendiente' }}</p></div><div class="rounded-xl bg-white p-4"><p class="text-xs font-bold uppercase text-slate-500">Diferencia total</p><p class="mt-1 text-lg font-black">{{ $summary['reconciliation_difference'] !== null ? 'RD$ '.number_format($summary['reconciliation_difference'],2) : 'Pendiente' }}</p></div></div></section>

<style nonce="{{ $cspNonce ?? '' }}">
.cash-close-document { font-family:Arial,sans-serif; color:#111827; }
.cash-close-document { --invoice-primary:{{ $templateSettings['primary_color'] }}; --invoice-accent:{{ $templateSettings['accent_color'] }}; }
.cash-close-document-sheet { width:100%; max-width:850px; border-radius:1.5rem; }
    .cash-close-document-80mm { width:80mm; max-width:100%; border-radius:.75rem; line-height:1.3; }
.cash-close-sheet-header { background:var(--invoice-primary); }
.cash-close-laser-header { border-bottom:3px solid var(--invoice-primary); color:var(--invoice-primary); }
.cash-close-accent { border-color:var(--invoice-accent) !important; color:var(--invoice-primary); }
@media print {
    html, body { height:auto !important; overflow:visible !important; background:#fff !important; }
    body > div.min-h-screen { display:block !important; height:auto !important; min-height:0 !important; overflow:visible !important; }
    #sidebar, #sidebar-overlay, body > div.min-h-screen > div > header, .no-print { display:none !important; }
    body > div.min-h-screen > div { height:auto !important; overflow:visible !important; }
    main { max-width: none !important; padding: 0 !important; }
    .cash-close-document { border:0 !important; border-radius:0 !important; box-shadow:none !important; margin:0 auto !important; }
    .cash-close-document-80mm { width:80mm !important; max-width:80mm !important; }
    .print-break-avoid { break-inside: avoid; }
    .cash-close-document table { font-size: {{ $isLaser ? '7px' : '10px' }} !important; }
    .cash-close-document-80mm .cash-close-body { padding:3mm !important; }
    .cash-close-document-80mm th, .cash-close-document-80mm td { padding:1.5mm 1mm !important; }
    .cash-close-document [class*="bg-"] { background:#fff !important; color:#111 !important; }
}
@if($isLaser)
@page { size:80mm auto; margin:0; }
@elseif($templateSettings['paper_size']==='LETTER')
@page { size:Letter; margin:12mm; }
@else
@page { size:A4; margin:12mm; }
@endif
</style>

<div class="no-print mb-6 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
    <div><a href="{{ route('cash.index') }}" class="text-sm font-bold text-blue-700">← Volver a turnos y caja</a><p class="mt-1 text-sm text-slate-500">Plantilla aplicada: <b>{{ $templateSettings['name'] }}</b> · {{ $isLaser ? 'Recibo 80 mm' : $templateSettings['paper_size'].' · hoja completa para impresora láser' }}</p></div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('cash.pdf', $shift) }}" class="rounded-xl bg-blue-600 px-5 py-3 text-sm font-black text-white">Descargar PDF</a>
        <a href="{{ route('cash.print', $shift) }}" target="_blank" rel="noopener" class="rounded-xl bg-slate-950 px-5 py-3 text-sm font-black text-white">{{ $shift->status === 'closed' ? 'Imprimir desde navegador' : 'Imprimir vista preliminar' }}</a>
    </div>
</div>

<article class="cash-close-document {{ $isLaser ? 'cash-close-document-80mm' : 'cash-close-document-sheet' }} mx-auto overflow-hidden border border-slate-300 bg-white shadow-xl">
    @if($isLaser)
        <header class="cash-close-laser-header p-5 text-center">@if($company->logo_path)<img src="{{ route('company.logo') }}" class="mx-auto mb-3 h-14 max-w-28 object-contain" alt="Logo de {{ $company->trade_name ?: $company->legal_name }}">@endif<h1 class="text-xl font-black">{{ $company->trade_name ?: $company->legal_name }}</h1><p class="mt-1 text-xs">RNC: {{ $company->tax_id ?: 'No registrado' }}</p>@if($company->address)<p class="text-xs">{{ $company->address }}</p>@endif @if($company->phone)<p class="text-xs">Tel. {{ $company->phone }}</p>@endif</header>
        <div class="cash-close-accent border-b px-5 py-4 text-center"><p class="font-black">REPORTE DE CIERRE DE CAJA</p><p class="mt-2 rounded-lg border px-2 py-2 text-base font-black">{{ $shift->shift_number }}</p><p class="mt-2 text-xs font-bold">{{ $statusLabels[$shift->status] ?? $shift->status }} · {{ now()->format('d/m/Y H:i') }}</p></div>
    @else
        <header class="cash-close-sheet-header flex items-start justify-between gap-6 p-7 text-white"><div class="flex items-start gap-4">@if($company->logo_path)<span class="rounded-xl bg-white p-2"><img src="{{ route('company.logo') }}" class="h-14 max-w-28 object-contain" alt="Logo"></span>@endif<div><p class="text-2xl font-black">{{ $company->trade_name ?: $company->legal_name }}</p><p class="mt-1 text-xs opacity-85">RNC: {{ $company->tax_id ?: 'No registrado' }}</p><p class="text-xs opacity-85">{{ $company->address ?: $shift->station->address }}</p>@if($company->phone)<p class="text-xs opacity-85">Tel. {{ $company->phone }}</p>@endif</div></div><div class="text-right"><p class="text-lg font-black">REPORTE DE CIERRE DE CAJA</p><p class="mt-2 rounded-lg bg-white/15 px-3 py-2 font-black">{{ $shift->shift_number }}</p><p class="mt-2 text-xs">{{ $statusLabels[$shift->status] ?? $shift->status }} · {{ now()->format('d/m/Y H:i') }}</p></div></header>
    @endif
    @if($shift->status !== 'closed')<div class="border-b border-amber-300 bg-amber-50 p-3 text-center text-sm font-bold text-amber-900">Documento preliminar: este turno aún no tiene cierre administrativo definitivo.</div>@endif

    <div class="cash-close-body space-y-7 {{ $isLaser ? 'p-4 text-[10px]' : 'p-7' }}">
        <section class="print-break-avoid grid gap-3 {{ $isLaser ? 'grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-4' }}">
            <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-bold uppercase text-slate-500">Apertura</p><p class="mt-1 font-black">{{ $shift->opened_at->format('d/m/Y H:i') }}</p><p class="text-xs text-slate-500">{{ $shift->opener->name }}</p></div>
            <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-bold uppercase text-slate-500">Entrega del cuadre</p><p class="mt-1 font-black">{{ $shift->submitted_at?->format('d/m/Y H:i') ?? 'Pendiente' }}</p><p class="text-xs text-slate-500">{{ $shift->submitter?->name ?? '—' }}</p></div>
            <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs font-bold uppercase text-slate-500">Aprobación</p><p class="mt-1 font-black">{{ $shift->closed_at?->format('d/m/Y H:i') ?? 'Pendiente' }}</p><p class="text-xs text-slate-500">{{ $shift->approver?->name ?? '—' }}</p></div>
            <div class="rounded-xl bg-blue-50 p-4"><p class="text-xs font-bold uppercase text-blue-700">Ventas completadas</p><p class="mt-1 text-xl font-black text-blue-950">{{ $summary['sales_count'] }}</p><p class="text-xs text-blue-700">{{ number_format($summary['gallons'],4) }} galones</p></div>
        </section>

        <section class="print-break-avoid overflow-hidden rounded-2xl border border-slate-200">
            <div class="border-b border-slate-200 bg-slate-50 px-5 py-3"><h2 class="font-black">Cuadre por método de pago</h2><p class="text-xs text-slate-500">Esperado frente al total contado o verificado por el cajero.</p></div>
            <div class="divide-y divide-slate-100">@foreach($paymentLabels as $key => $label)@php($expected=(float)($expectedPaymentTotals[$key] ?? 0))@if($key === 'cash' || $expected > 0)<div class="px-5 py-3"><div class="flex items-center justify-between gap-4"><b class="text-sm">{{ $label }}</b><div class="text-right"><p class="font-black">{{ array_key_exists($key, $countedPaymentTotals) && $countedPaymentTotals[$key] !== null ? 'RD$ '.number_format((float)$countedPaymentTotals[$key],2) : 'No registrado' }}</p><p class="text-xs text-slate-500">Esperado: RD$ {{ number_format($expected,2) }}</p></div></div><p class="mt-1 text-right text-xs font-bold {{ abs((float)($paymentDifferences[$key] ?? 0)) > .01 ? 'text-red-700' : 'text-emerald-700' }}">Diferencia: {{ array_key_exists($key, $paymentDifferences) && $paymentDifferences[$key] !== null ? 'RD$ '.number_format((float)$paymentDifferences[$key],2) : '—' }}</p></div>@endif @endforeach</div>
            <div class="grid gap-3 border-t border-slate-300 bg-white p-5 text-slate-900 {{ $isLaser ? 'grid-cols-1' : 'sm:grid-cols-3' }}"><div><p class="text-xs text-slate-500">Total vendido</p><p class="text-lg font-black">RD$ {{ number_format($summary['sales_total'],2) }}</p></div><div><p class="text-xs text-slate-500">Total verificado</p><p class="text-lg font-black">{{ $summary['counted_reconciliation_total'] !== null ? 'RD$ '.number_format($summary['counted_reconciliation_total'],2) : 'Pendiente' }}</p></div><div><p class="text-xs text-slate-500">Diferencia total</p><p class="text-lg font-black">{{ $summary['reconciliation_difference'] !== null ? 'RD$ '.number_format($summary['reconciliation_difference'],2) : 'Pendiente' }}</p></div></div>
            <div class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500">El efectivo esperado incluye fondo inicial (RD$ {{ number_format((float)$shift->opening_cash,2) }}), ventas en efectivo, entradas y salidas. Los demás métodos corresponden a ventas verificadas.</div>
            @if($summary['voided_count'])<p class="m-4 rounded-xl bg-red-50 p-3 text-xs font-bold text-red-800">Facturas anuladas conservadas en el turno: {{ $summary['voided_count'] }}</p>@endif
        </section>

        @if(!empty($ecfSummary['by_type']))
        <section class="print-break-avoid overflow-hidden rounded-2xl border border-slate-200">
            <div class="border-b border-slate-200 bg-slate-50 px-5 py-3">
                <h2 class="font-black">Conciliación Fiscal e-CF del Turno</h2>
                <p class="text-xs text-slate-500">Comprobantes emitidos individualmente y estado de transmisión DGII.</p>
            </div>
            <div class="grid gap-3 p-4 {{ $isLaser ? 'grid-cols-2' : 'sm:grid-cols-4' }} text-xs">
                <div class="rounded-xl bg-emerald-50 p-3"><span class="block text-emerald-700 font-bold">Aceptados / Recibidos</span><b class="text-base text-emerald-950">{{ $ecfSummary['accepted'] }}</b></div>
                <div class="rounded-xl bg-blue-50 p-3"><span class="block text-blue-700 font-bold">En proceso / Cola</span><b class="text-base text-blue-950">{{ $ecfSummary['processing'] }}</b></div>
                <div class="rounded-xl bg-amber-50 p-3"><span class="block text-amber-800 font-bold">Contingencia</span><b class="text-base text-amber-950">{{ $ecfSummary['contingency'] }}</b></div>
                <div class="rounded-xl bg-red-50 p-3"><span class="block text-red-700 font-bold">Rechazados / Error</span><b class="text-base text-red-950">{{ $ecfSummary['errors'] }}</b></div>
            </div>
            <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-600 flex flex-wrap gap-3">
                @foreach($ecfSummary['by_type'] as $docCode => $meta)
                    <span><b>{{ $docCode }}:</b> {{ $meta['count'] }} (RD$ {{ number_format($meta['total'], 2) }})</span>
                @endforeach
            </div>
        </section>
        @endif

        <section class="print-break-avoid"><h2 class="mb-3 text-lg font-black">Conciliación de dispensadores</h2>@if($isLaser)<div class="space-y-2">@foreach($shift->readings as $reading)<article class="rounded-xl border border-slate-200 p-3"><div class="flex justify-between border-b border-slate-100 pb-2"><b>{{ $reading->dispenser->code }}</b><span>Diferencia: <b>{{ $reading->difference_gallons !== null ? number_format((float)$reading->difference_gallons,4) : '—' }}</b></span></div><dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1"><div><dt class="text-slate-500">Apertura</dt><dd class="font-bold">{{ number_format((float)$reading->opening_totalizer,4) }}</dd></div><div><dt class="text-slate-500">Cierre</dt><dd class="font-bold">{{ $reading->closing_totalizer !== null ? number_format((float)$reading->closing_totalizer,4) : '—' }}</dd></div><div><dt class="text-slate-500">Medidor</dt><dd class="font-bold">{{ $reading->meter_gallons !== null ? number_format((float)$reading->meter_gallons,4) : '—' }}</dd></div><div><dt class="text-slate-500">Ventas</dt><dd class="font-bold">{{ $reading->registered_gallons !== null ? number_format((float)$reading->registered_gallons,4) : '—' }}</dd></div></dl></article>@endforeach</div>@else<div class="overflow-x-auto rounded-2xl border border-slate-200"><table class="min-w-full" data-responsive-table><thead class="bg-slate-50"><tr><th class="px-4 py-3 text-left text-xs uppercase text-slate-500">Dispensador</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Apertura</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Cierre</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Medidor</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Ventas</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Diferencia</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach($shift->readings as $reading)<tr><td class="px-4 py-3 font-bold">{{ $reading->dispenser->code }}</td><td class="px-4 py-3 text-right">{{ number_format((float)$reading->opening_totalizer,4) }}</td><td class="px-4 py-3 text-right">{{ $reading->closing_totalizer !== null ? number_format((float)$reading->closing_totalizer,4) : '—' }}</td><td class="px-4 py-3 text-right">{{ $reading->meter_gallons !== null ? number_format((float)$reading->meter_gallons,4) : '—' }}</td><td class="px-4 py-3 text-right">{{ $reading->registered_gallons !== null ? number_format((float)$reading->registered_gallons,4) : '—' }}</td><td class="px-4 py-3 text-right font-bold">{{ $reading->difference_gallons !== null ? number_format((float)$reading->difference_gallons,4) : '—' }}</td></tr>@endforeach</tbody></table></div>@endif</section>

        <section><h2 class="mb-3 text-lg font-black">Ventas del turno</h2>@if($isLaser)<div class="space-y-2">@forelse($completedSales as $sale)<article class="rounded-xl border border-slate-200 p-3"><div class="flex justify-between gap-2"><div><b>{{ $sale->sale_number }}</b><p class="text-slate-500">{{ $sale->invoice?->ncf ?? 'Sin NCF' }}</p></div><b>RD$ {{ number_format((float)$sale->total,2) }}</b></div><p class="mt-2 border-t border-slate-100 pt-2">{{ $sale->sold_at->format('H:i') }} · {{ $sale->dispenser?->code ?? '—' }} · {{ number_format((float)$sale->gallons,4) }} gal · {{ $salePaymentLabels[$sale->payment_method] ?? ucfirst($sale->payment_method) }}</p></article>@empty<p class="rounded-xl bg-slate-50 p-4 text-center text-slate-500">No hay ventas completadas en este turno.</p>@endforelse</div>@else<div class="overflow-x-auto rounded-2xl border border-slate-200"><table class="min-w-full" data-responsive-table><thead class="bg-slate-50"><tr><th class="px-3 py-3 text-left text-xs uppercase text-slate-500">Hora</th><th class="px-3 py-3 text-left text-xs uppercase text-slate-500">Venta / NCF</th><th class="px-3 py-3 text-left text-xs uppercase text-slate-500">Dispensador</th><th class="px-3 py-3 text-right text-xs uppercase text-slate-500">Galones</th><th class="px-3 py-3 text-left text-xs uppercase text-slate-500">Pago</th><th class="px-3 py-3 text-right text-xs uppercase text-slate-500">Total</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse($completedSales as $sale)<tr><td class="px-3 py-3">{{ $sale->sold_at->format('H:i') }}</td><td class="px-3 py-3"><b>{{ $sale->sale_number }}</b><br><span class="text-xs text-slate-500">{{ $sale->invoice?->ncf ?? 'Sin NCF' }}</span></td><td class="px-3 py-3">{{ $sale->dispenser?->code ?? '—' }}</td><td class="px-3 py-3 text-right">{{ number_format((float)$sale->gallons,4) }}</td><td class="px-3 py-3">{{ $salePaymentLabels[$sale->payment_method] ?? ucfirst($sale->payment_method) }}</td><td class="px-3 py-3 text-right font-bold">RD$ {{ number_format((float)$sale->total,2) }}</td></tr>@empty<tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">No hay ventas completadas en este turno.</td></tr>@endforelse</tbody></table></div>@endif</section>

        @if($manualMovements->isNotEmpty())<section class="print-break-avoid"><h2 class="mb-3 text-lg font-black">Movimientos extraordinarios</h2><div class="overflow-x-auto rounded-2xl border border-slate-200"><table class="min-w-full" data-responsive-table><thead class="bg-slate-50"><tr><th class="px-4 py-3 text-left text-xs uppercase text-slate-500">Hora</th><th class="px-4 py-3 text-left text-xs uppercase text-slate-500">Tipo</th><th class="px-4 py-3 text-left text-xs uppercase text-slate-500">Concepto</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Monto</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach($manualMovements as $movement)<tr><td class="px-4 py-3">{{ $movement->created_at->format('d/m/Y H:i') }}</td><td class="px-4 py-3 font-bold">{{ $movement->direction === 'in' ? 'Entrada' : 'Salida' }}</td><td class="px-4 py-3">{{ $movement->description }}</td><td class="px-4 py-3 text-right font-bold">{{ $movement->direction === 'in' ? '+' : '−' }} RD$ {{ number_format((float)$movement->amount,2) }}</td></tr>@endforeach</tbody></table></div></section>@endif

        <section class="print-break-avoid grid gap-10 pt-12 {{ $isLaser ? 'grid-cols-1' : 'sm:grid-cols-2' }}">
            <div class="border-t border-slate-900 pt-3 text-center"><p class="font-black">Firma del cajero(a)</p><p class="mt-1 text-sm">{{ $shift->submitter?->name ?? $shift->opener->name }}</p><p class="mt-5 text-xs text-slate-500">Fecha: ____________________</p></div>
            <div class="border-t border-slate-900 pt-3 text-center"><p class="font-black">Firma de administrador / supervisor</p><p class="mt-1 text-sm">{{ $shift->approver?->name ?? 'Nombre: ______________________________' }}</p><p class="mt-5 text-xs text-slate-500">Fecha: ____________________</p></div>
        </section>
        @if(($creditReceipts ?? collect())->isNotEmpty())
        <section class="print-break-avoid mt-6">
            <h2 class="mb-3 text-lg font-black">Cobros de facturas a crédito</h2>
            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-full" data-responsive-table>
                    <thead class="bg-slate-50"><tr><th class="px-4 py-3 text-left text-xs uppercase text-slate-500">Hora</th><th class="px-4 py-3 text-left text-xs uppercase text-slate-500">Factura</th><th class="px-4 py-3 text-right text-xs uppercase text-slate-500">Monto</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($creditReceipts as $movement)
                            <tr>
                                <td class="px-4 py-3">{{ $movement->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">{{ $movement->description }}</td>
                                <td class="px-4 py-3 text-right font-bold">{{ $movement->direction === 'in' ? '+' : '−' }} RD$ {{ number_format((float) $movement->amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endif
        <footer class="cash-close-accent mt-6 border-t pt-4 text-center text-xs"><p class="font-bold">{{ $templateSettings['footer_text'] }}</p><p class="mt-1 text-slate-500">Reporte administrativo generado por GLP Control · Conserve este documento firmado.</p></footer>
    </div>
</article>
@if($autoPrint ?? false)
<script nonce="{{ $cspNonce ?? '' }}">
    window.addEventListener('load', () => window.print(), { once: true });
</script>
@endif
@endsection
