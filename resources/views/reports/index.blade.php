@extends('layouts.app')
@section('title','Centro de control · GLP Control')
@section('heading','Reportes')

@php
    $severity = [
        'critical' => ['label' => 'Crítico', 'badge' => 'bg-red-100 text-red-800', 'border' => 'border-red-200', 'dot' => 'bg-red-500'],
        'high' => ['label' => 'Alto', 'badge' => 'bg-orange-100 text-orange-800', 'border' => 'border-orange-200', 'dot' => 'bg-orange-500'],
        'medium' => ['label' => 'Atención', 'badge' => 'bg-amber-100 text-amber-800', 'border' => 'border-amber-200', 'dot' => 'bg-amber-500'],
        'ok' => ['label' => 'Controlado', 'badge' => 'bg-emerald-100 text-emerald-800', 'border' => 'border-emerald-200', 'dot' => 'bg-emerald-500'],
    ];
    $scoreTone = match($report['control_status']) {
        'stable' => ['label' => 'Estable', 'color' => '#10b981', 'text' => 'text-emerald-300'],
        'attention' => ['label' => 'Atención', 'color' => '#f59e0b', 'text' => 'text-amber-300'],
        default => ['label' => 'Riesgo alto', 'color' => '#ef4444', 'text' => 'text-red-300'],
    };
    $maxDailyRevenue = max(1, (float) $report['trend']->max('revenue'));
    $maxDispenserGallons = max(1, (float) $report['by_dispenser']->max('gallons'));
    $maxLeakage = max(1, (float) $report['leakage']->max('estimated_amount'));
    $methodColors = ['cash' => 'bg-emerald-500', 'card' => 'bg-blue-500', 'transfer' => 'bg-violet-500', 'bonogas' => 'bg-amber-500', 'cheque' => 'bg-slate-500', 'credit' => 'bg-rose-500'];
@endphp

<style nonce="{{ $cspNonce ?? '' }}">
    #control-score-ring { background: conic-gradient({{ $scoreTone['color'] }} {{ max(0, min(100, (float) $report['control_score'])) }}%, rgba(255,255,255,.12) 0); }
    @foreach($report['leakage'] as $item)
        #leakage-bar-{{ $loop->index }} { width: {{ $item['estimated_amount'] > 0 ? min(100, max(3, ((float) $item['estimated_amount'] / $maxLeakage) * 100)) : 0 }}%; }
    @endforeach
    @foreach($report['trend'] as $day)
        #daily-revenue-{{ $loop->index }} { height: {{ $day['revenue'] > 0 ? min(190, max(5, ((float) $day['revenue'] / $maxDailyRevenue) * 190)) : 2 }}px; }
    @endforeach
    @foreach($report['payment_mix'] as $method)
        #payment-mix-{{ $loop->index }} { width: {{ max(0, min(100, (float) $method['percent'])) }}%; }
    @endforeach
    @foreach($report['by_dispenser'] as $item)
        #dispenser-bar-{{ $loop->index }} { width: {{ min(100, max(3, ((float) $item['gallons'] / $maxDispenserGallons) * 100)) }}%; }
    @endforeach
</style>

@section('content')
<div class="space-y-7">
    <header class="flex flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
        <div>
            <p class="text-xs font-black uppercase tracking-[.2em] text-blue-600">Inteligencia operativa local</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950 sm:text-4xl">Centro de control ejecutivo</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">Productividad, inventario, caja y salud de equipos en una sola vista. El análisis se calcula dentro del sistema y no envía información a servicios externos.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('invoice-exports.index') }}" class="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-4 py-3 text-sm font-black text-white shadow-sm transition hover:bg-blue-700">
                <x-icon name="download" class="h-4 w-4"/>
                <span>Exportar facturas</span>
            </a>
            <div class="rounded-2xl border border-slate-200 bg-white p-2 shadow-sm" aria-label="Período del reporte">
                <div class="flex items-center gap-1">
                    @foreach([7 => '7 días', 30 => '30 días', 90 => '90 días'] as $days => $label)
                        <a href="{{ route('reports.index', ['period' => $days]) }}" class="rounded-xl px-4 py-2.5 text-sm font-black transition {{ $report['period']['days'] === $days ? 'bg-slate-950 text-white shadow-lg' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-950' }}" @if($report['period']['days'] === $days) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            </div>
        </div>
    </header>

    <section class="overflow-hidden rounded-3xl bg-slate-950 text-white shadow-xl shadow-slate-300/30">
        <div class="grid xl:grid-cols-[260px_1fr]">
            <div class="grid place-items-center border-b border-white/10 p-7 xl:border-b-0 xl:border-r">
                <div id="control-score-ring" class="relative grid h-40 w-40 place-items-center rounded-full">
                    <div class="grid h-28 w-28 place-items-center rounded-full bg-slate-950 text-center">
                        <div><p class="text-4xl font-black">{{ $report['control_score'] }}</p><p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Control / 100</p></div>
                    </div>
                </div>
                <p class="mt-4 text-sm font-black {{ $scoreTone['text'] }}">{{ $scoreTone['label'] }}</p>
            </div>
            <div class="p-7 sm:p-9">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[.18em] text-blue-300">Resumen inteligente</p>
                        <p class="mt-1 text-xs text-slate-400">{{ $station->name }} · {{ $report['period']['label'] }}</p>
                    </div>
                    <span class="rounded-full bg-white/10 px-3 py-1.5 text-xs font-bold text-slate-300">Actualizado {{ $report['generated_at']->format('d/m/Y H:i') }}</span>
                </div>
                <p class="mt-6 max-w-5xl text-lg font-semibold leading-8 text-slate-100">{{ $report['summary'] }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="#alertas" class="rounded-xl bg-white px-4 py-2.5 text-sm font-black text-slate-950 transition hover:bg-blue-50">Ver acciones prioritarias</a>
                    <a href="#productividad" class="rounded-xl border border-white/20 px-4 py-2.5 text-sm font-black text-white transition hover:bg-white/10">Analizar productividad</a>
                </div>
            </div>
        </div>
    </section>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6" aria-label="Indicadores principales">
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm xl:col-span-2">
            <p class="text-xs font-black uppercase tracking-wider text-slate-400">Ventas netas</p>
            <p class="mt-3 text-3xl font-black text-slate-950">RD$ {{ number_format($report['sales']['revenue'], 2) }}</p>
            <p class="mt-2 text-xs font-bold {{ ($report['sales']['revenue_trend'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                @if($report['sales']['revenue_trend'] === null) Sin período comparable
                @else {{ $report['sales']['revenue_trend'] >= 0 ? '▲' : '▼' }} {{ number_format(abs($report['sales']['revenue_trend']), 1) }}% vs. período anterior
                @endif
            </p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider text-slate-400">Galones vendidos</p>
            <p class="mt-3 text-3xl font-black text-blue-700">{{ number_format($report['sales']['gallons'], 2) }}</p>
            <p class="mt-2 text-xs text-slate-500">{{ number_format($report['inventory']['average_daily_gallons'], 2) }} gal/día</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider text-slate-400">Margen bruto</p>
            <p class="mt-3 text-3xl font-black {{ $report['sales']['gross_margin'] >= 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ number_format($report['sales']['margin_percent'], 1) }}%</p>
            <p class="mt-2 text-xs text-slate-500">RD$ {{ number_format($report['sales']['gross_margin'], 2) }}</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider text-slate-400">Inventario actual</p>
            <p class="mt-3 text-3xl font-black text-slate-950">{{ number_format($report['inventory']['current'], 2) }}</p>
            <p class="mt-2 text-xs text-slate-500">{{ number_format($report['inventory']['level_percent'], 1) }}% de capacidad</p>
        </article>
        <article class="rounded-2xl border {{ $report['estimated_loss'] > 0 ? 'border-red-200 bg-red-50' : 'border-emerald-200 bg-emerald-50' }} p-5 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider {{ $report['estimated_loss'] > 0 ? 'text-red-500' : 'text-emerald-600' }}">Pérdida potencial</p>
            <p class="mt-3 text-3xl font-black {{ $report['estimated_loss'] > 0 ? 'text-red-700' : 'text-emerald-700' }}">RD$ {{ number_format($report['estimated_loss'], 2) }}</p>
            <p class="mt-2 text-xs {{ $report['estimated_loss'] > 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ number_format($report['loss_ratio'], 2) }}% de ventas</p>
        </article>
    </section>

    <section id="alertas" class="grid gap-6 xl:grid-cols-[1.25fr_.75fr]">
        <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">
            <div class="flex items-start justify-between gap-4">
                <div><p class="text-xs font-black uppercase tracking-wider text-red-500">Prevención de pérdidas y daños</p><h2 class="mt-1 text-xl font-black text-slate-950">Acciones prioritarias</h2></div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-black text-slate-600">{{ $report['findings']->count() }} hallazgo(s)</span>
            </div>
            <div class="mt-5 space-y-3">
                @foreach($report['findings'] as $finding)
                    @php($style = $severity[$finding['severity']])
                    <div class="rounded-2xl border {{ $style['border'] }} p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="flex min-w-0 gap-3">
                                <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $style['dot'] }}"></span>
                                <div>
                                    <div class="flex flex-wrap items-center gap-2"><h3 class="font-black text-slate-900">{{ $finding['title'] }}</h3><span class="rounded-full px-2 py-0.5 text-[10px] font-black uppercase {{ $style['badge'] }}">{{ $style['label'] }}</span></div>
                                    <p class="mt-1 text-sm text-slate-600">{{ $finding['detail'] }}</p>
                                    <p class="mt-2 text-xs leading-5 text-slate-500"><strong class="text-slate-700">Acción:</strong> {{ $finding['recommendation'] }}</p>
                                </div>
                            </div>
                            <a href="{{ route($finding['route'], $finding['route'] === 'reports.index' ? ['period' => $report['period']['days']] : []) }}" class="shrink-0 text-xs font-black text-blue-700 hover:text-blue-900">Revisar →</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </article>

        <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">
            <p class="text-xs font-black uppercase tracking-wider text-slate-400">Exposición por fuente</p>
            <h2 class="mt-1 text-xl font-black text-slate-950">¿Dónde se pueden perder activos?</h2>
            <div class="mt-6 space-y-5">
                @foreach($report['leakage'] as $item)
                    <div>
                        <div class="flex items-end justify-between gap-3"><p class="text-sm font-bold text-slate-700">{{ $item['label'] }}</p><p class="text-right text-sm font-black text-slate-950">RD$ {{ number_format($item['estimated_amount'], 2) }}<span class="block text-[10px] font-medium text-slate-400">{{ number_format($item['quantity'], 2) }} {{ $item['unit'] }}</span></p></div>
                        <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100"><div id="leakage-bar-{{ $loop->index }}" class="h-full rounded-full {{ $item['estimated_amount'] > 0 ? 'bg-red-500' : 'bg-emerald-400' }}"></div></div>
                    </div>
                @endforeach
            </div>
            <p class="mt-6 rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-500">Las cifras son señales de conciliación, no una acusación. Deben confirmarse con lecturas, documentos y cierres antes de registrar un ajuste.</p>
        </article>
    </section>

    <section id="productividad" class="grid gap-6 xl:grid-cols-[1.4fr_.6fr]">
        <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-col gap-2 border-b border-slate-100 p-6 sm:flex-row sm:items-end sm:justify-between">
                <div><p class="text-xs font-black uppercase tracking-wider text-blue-600">Productividad</p><h2 class="mt-1 text-xl font-black text-slate-950">{{ $report['period']['days'] === 7 ? 'Ventas por día' : 'Ventas por semana' }}</h2></div>
                <p class="text-xs text-slate-400">Altura = ingresos · etiqueta = galones</p>
            </div>
            <div class="overflow-x-auto p-6">
                <div class="flex h-64 min-w-0 items-end gap-2 border-b border-slate-200">
                    @foreach($report['trend'] as $day)
                        <div class="group flex min-w-[22px] flex-1 flex-col items-center justify-end" title="{{ $day['date'] }}: RD$ {{ number_format($day['revenue'], 2) }}, {{ number_format($day['gallons'], 2) }} gal">
                            <span class="mb-1 hidden text-[9px] font-bold text-slate-400 sm:block">{{ $day['gallons'] > 0 ? number_format($day['gallons'], 1) : '' }}</span>
                            <div id="daily-revenue-{{ $loop->index }}" class="w-full rounded-t-md bg-blue-500 transition group-hover:bg-blue-700"></div>
                            <span class="mt-2 -rotate-45 text-[9px] font-bold text-slate-400">{{ $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @if($report['period']['days'] > 7)
                <div class="border-t border-slate-100 px-6 py-4">
                    <p class="text-xs font-black uppercase tracking-wider text-slate-400">Últimos días con ventas</p>
                    <div class="table-scroll table-scroll-sticky mt-3">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-[10px] font-black uppercase text-slate-400"><th class="py-2">Día</th><th class="py-2 text-right">Ventas</th><th class="py-2 text-right">Galones</th><th class="py-2 text-right">Total</th></tr></thead>
                            <tbody>
                                @forelse($report['active_days'] as $day)
                                    <tr class="border-t border-slate-100"><td class="py-2 font-semibold">{{ \Carbon\Carbon::parse($day['date'])->format('d/m/Y') }}</td><td class="py-2 text-right">{{ $day['count'] }}</td><td class="py-2 text-right">{{ number_format($day['gallons'], 2) }}</td><td class="py-2 text-right font-black">RD$ {{ number_format($day['revenue'], 2) }}</td></tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-slate-500">No hay ventas en el período.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </article>

        <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider text-violet-600">Medios de pago</p>
            <h2 class="mt-1 text-xl font-black text-slate-950">Composición de ingresos</h2>
            <div class="mt-6 flex h-4 overflow-hidden rounded-full bg-slate-100" aria-label="Distribución por medio de pago">
                @foreach($report['payment_mix'] as $method)
                    <div id="payment-mix-{{ $loop->index }}" class="{{ $methodColors[$method['method']] ?? 'bg-slate-500' }}" title="{{ $method['label'] }}: {{ $method['percent'] }}%"></div>
                @endforeach
            </div>
            <div class="mt-6 space-y-4">
                @forelse($report['payment_mix'] as $method)
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full {{ $methodColors[$method['method']] ?? 'bg-slate-500' }}"></span><span class="text-sm font-bold text-slate-700">{{ $method['label'] }}</span></div>
                                <div class="text-right"><p class="text-sm font-black text-slate-950">RD$ {{ number_format($method['total'], 2) }}</p><p class="text-[10px] text-slate-400">{{ $method['percent'] }}% · {{ $method['count'] }} {{ $method['count'] === 1 ? 'venta' : 'ventas' }}</p></div>
                    </div>
                @empty
                    <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">No hay ventas en el período.</p>
                @endforelse
            </div>
            <div class="mt-6 grid grid-cols-2 gap-3 border-t border-slate-100 pt-5">
                <div><p class="text-[10px] font-black uppercase text-slate-400">Ticket promedio</p><p class="mt-1 font-black">RD$ {{ number_format($report['sales']['average_ticket'], 2) }}</p></div>
                <div><p class="text-[10px] font-black uppercase text-slate-400">Anulaciones</p><p class="mt-1 font-black">{{ $report['voided']['count'] }} · RD$ {{ number_format($report['voided']['amount'], 2) }}</p></div>
            </div>
        </article>
    </section>

    <section id="credito" class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-slate-100 p-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-black uppercase tracking-wider text-rose-600">Facturación a crédito</p>
                <h2 class="mt-1 text-xl font-black text-slate-950">Cobros aplicados a facturas</h2>
                <p class="mt-1 text-sm text-slate-500">Lo facturado a crédito no entra a la caja hasta que se cobra. Cada recibo conserva el comprobante.</p>
            </div>
            <a href="{{ route('receivables.index') }}" class="text-xs font-black text-blue-700">Ver cuentas por cobrar →</a>
        </div>
        <div class="grid gap-3 p-6 sm:grid-cols-3">
            <article class="rounded-2xl bg-slate-50 p-4"><p class="text-[10px] font-black uppercase text-slate-400">Facturado a crédito</p><p class="mt-2 text-2xl font-black">RD$ {{ number_format($report['credit']['charged'], 2) }}</p><p class="mt-1 text-xs text-slate-500">Emitido en el período</p></article>
            <article class="rounded-2xl bg-emerald-50 p-4"><p class="text-[10px] font-black uppercase text-emerald-700">Cobrado</p><p class="mt-2 text-2xl font-black text-emerald-800">RD$ {{ number_format($report['credit']['collected'], 2) }}</p><p class="mt-1 text-xs text-emerald-700">Recibos del período</p></article>
            <article class="rounded-2xl {{ $report['credit']['overdue_count'] > 0 ? 'bg-red-50' : 'bg-amber-50' }} p-4"><p class="text-[10px] font-black uppercase {{ $report['credit']['overdue_count'] > 0 ? 'text-red-600' : 'text-amber-700' }}">Saldo por cobrar</p><p class="mt-2 text-2xl font-black">RD$ {{ number_format($report['credit']['open_balance'], 2) }}</p><p class="mt-1 text-xs text-slate-600">{{ $report['credit']['open_count'] }} abierta(s)@if($report['credit']['overdue_count'] > 0) · {{ $report['credit']['overdue_count'] }} vencida(s)@endif</p></article>
        </div>
        <div class="grid gap-6 border-t border-slate-100 p-6 xl:grid-cols-2">
            <div>
                <h3 class="font-black text-slate-900">Cobros del período</h3>
                <div class="table-scroll table-scroll-sticky mt-3">
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-[10px] font-black uppercase text-slate-400"><tr><th class="py-2">Recibo</th><th class="py-2">Factura a crédito</th><th class="py-2 text-right">Monto</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($report['credit']['receipts'] as $receipt)
                                <tr>
                                    <td class="py-3"><span class="font-semibold">{{ $receipt['number'] }}</span><span class="block text-xs text-slate-500">{{ $receipt['received_at']?->format('d/m/Y') }} · {{ $receipt['customer'] }} · {{ $receipt['method'] }}</span></td>
                                    <td class="py-3">
                                        @forelse($receipt['invoices'] as $invoice)
                                            <span class="block font-semibold">{{ $invoice['ncf'] ?: 'Sin comprobante' }}</span>
                                            @if($invoice['sale_id'])<a class="text-xs font-bold text-blue-700" href="{{ route('sales.show', $invoice['sale_id']) }}">{{ $invoice['sale_number'] }}</a>@endif
                                        @empty
                                            <span class="text-slate-500">Sin factura</span>
                                        @endforelse
                                    </td>
                                    <td class="py-3 text-right font-black">RD$ {{ number_format($receipt['amount'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="py-6 text-slate-500">No hay cobros en el período.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div>
                <h3 class="font-black text-slate-900">Facturas pendientes</h3>
                <div class="table-scroll table-scroll-sticky mt-3">
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-[10px] font-black uppercase text-slate-400"><tr><th class="py-2">Comprobante</th><th class="py-2">Vence</th><th class="py-2 text-right">Saldo</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($report['credit']['open_invoices'] as $invoice)
                                <tr>
                                    <td class="py-3"><a class="font-semibold text-blue-700" href="{{ route('receivables.show', $invoice['receivable_id']) }}">{{ $invoice['ncf'] ?: 'Sin comprobante' }}</a><span class="block text-xs text-slate-500">{{ $invoice['customer'] }}@if($invoice['sale_number']) · {{ $invoice['sale_number'] }}@endif</span></td>
                                    <td class="py-3 {{ $invoice['due_at'] && $invoice['due_at']->lt(now()) ? 'font-bold text-red-700' : '' }}">{{ $invoice['due_at']?->format('d/m/Y') }}</td>
                                    <td class="py-3 text-right font-black">RD$ {{ number_format($invoice['balance'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="py-6 text-slate-500">No hay saldos abiertos.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <section class="grid gap-6 xl:grid-cols-2">
        <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex items-end justify-between gap-3"><div><p class="text-xs font-black uppercase tracking-wider text-emerald-600">Rendimiento por activo</p><h2 class="mt-1 text-xl font-black">Ventas por manguera</h2></div><a href="{{ route('dispensers.index') }}" class="text-xs font-black text-blue-700">Ver equipos →</a></div>
            <div class="mt-6 space-y-5">
                @forelse($report['by_dispenser'] as $item)
                    <div>
                        <div class="flex items-end justify-between gap-3"><p class="text-sm font-black text-slate-700">{{ $item['code'] }} <span class="font-medium text-slate-400">· {{ $item['count'] }} {{ $item['count'] === 1 ? 'venta' : 'ventas' }}</span></p><p class="text-sm font-black">{{ number_format($item['gallons'], 2) }} gal</p></div>
                        <div class="mt-2 h-3 overflow-hidden rounded-full bg-slate-100"><div id="dispenser-bar-{{ $loop->index }}" class="h-full rounded-full bg-emerald-500"></div></div>
                        <p class="mt-1 text-right text-[10px] text-slate-400">RD$ {{ number_format($item['revenue'], 2) }}</p>
                    </div>
                @empty
                    <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">No hay ventas por manguera en el período.</p>
                @endforelse
            </div>
        </article>

        <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex items-end justify-between gap-3"><div><p class="text-xs font-black uppercase tracking-wider text-amber-600">Continuidad operativa</p><h2 class="mt-1 text-xl font-black">Salud de activos</h2></div><a href="{{ route('maintenance.index') }}" class="text-xs font-black text-blue-700">Gestionar →</a></div>
            <div class="mt-6 grid gap-3 sm:grid-cols-2">
                <div class="rounded-2xl bg-slate-950 p-5 text-white"><p class="text-xs font-bold text-slate-400">Cobertura estimada</p><p class="mt-2 text-3xl font-black">{{ $report['inventory']['coverage_days'] === null ? '—' : number_format($report['inventory']['coverage_days'], 1) }}</p><p class="mt-1 text-xs text-slate-400">días al ritmo actual</p></div>
                <div class="rounded-2xl {{ $report['equipment']['maintenance_overdue'] > 0 ? 'bg-red-50 text-red-900' : 'bg-emerald-50 text-emerald-900' }} p-5"><p class="text-xs font-bold opacity-70">Mantenimientos vencidos</p><p class="mt-2 text-3xl font-black">{{ $report['equipment']['maintenance_overdue'] }}</p><p class="mt-1 text-xs opacity-70">{{ $report['equipment']['critical_maintenance_overdue'] }} de prioridad alta/crítica</p></div>
                <div class="rounded-2xl bg-amber-50 p-5 text-amber-950"><p class="text-xs font-bold opacity-70">Calibraciones</p><p class="mt-2 text-3xl font-black">{{ $report['equipment']['calibration_overdue'] }}</p><p class="mt-1 text-xs opacity-70">vencidas · {{ $report['equipment']['calibration_missing'] }} sin fecha</p></div>
                <div class="rounded-2xl bg-blue-50 p-5 text-blue-950"><p class="text-xs font-bold opacity-70">Disponibilidad</p><p class="mt-2 text-3xl font-black">{{ max(0, $report['equipment']['total_dispensers'] - $report['equipment']['unavailable_dispensers']) }}/{{ $report['equipment']['total_dispensers'] }}</p><p class="mt-1 text-xs opacity-70">mangueras operativas</p></div>
            </div>
            <div class="mt-5 rounded-2xl border border-slate-200 p-4">
                <div class="flex items-center justify-between text-sm"><span class="font-bold text-slate-600">Próximos 7 días</span><span class="font-black">{{ $report['equipment']['maintenance_next7'] }} mantenimiento(s)</span></div>
                <div class="mt-3 flex items-center justify-between text-sm"><span class="font-bold text-slate-600">Turnos sin cierre final</span><span class="font-black">{{ $report['equipment']['open_shifts'] }}</span></div>
            </div>
        </article>
    </section>

    <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-slate-100 p-6 sm:flex-row sm:items-end sm:justify-between">
            <div><p class="text-xs font-black uppercase tracking-wider text-slate-400">Trazabilidad</p><h2 class="mt-1 text-xl font-black">Recepciones del período</h2></div>
            <a href="{{ route('purchases.index') }}" class="text-xs font-black text-blue-700">Ver todas las compras →</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full" data-responsive-table>
                <thead class="bg-slate-50"><tr><th class="px-6 py-3 text-left text-xs font-black uppercase text-slate-500">Documento</th><th class="px-6 py-3 text-left text-xs font-black uppercase text-slate-500">Proveedor</th><th class="px-6 py-3 text-right text-xs font-black uppercase text-slate-500">Facturado</th><th class="px-6 py-3 text-right text-xs font-black uppercase text-slate-500">Recibido</th><th class="px-6 py-3 text-right text-xs font-black uppercase text-slate-500">Diferencia</th><th class="px-6 py-3 text-left text-xs font-black uppercase text-slate-500">Estado</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($report['recent_purchases'] as $purchase)
                        @php($difference = (float) ($purchase->received_difference_gallons ?? ((float)$purchase->gallons_received - (float)$purchase->gallons_invoiced)))
                        <tr>
                            <td class="px-6 py-4 text-sm font-black text-slate-900">{{ $purchase->invoice_number ?: $purchase->document_number }}</td>
                            <td class="px-6 py-4 text-sm text-slate-600">{{ $purchase->supplier?->trade_name ?: $purchase->supplier_name }}</td>
                            <td class="px-6 py-4 text-right text-sm">{{ number_format((float)$purchase->gallons_invoiced, 2) }} gal</td>
                            <td class="px-6 py-4 text-right text-sm">{{ number_format((float)$purchase->gallons_received, 2) }} gal</td>
                            <td class="px-6 py-4 text-right text-sm font-black {{ $difference < 0 ? 'text-red-600' : ($difference > 0 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $difference > 0 ? '+' : '' }}{{ number_format($difference, 2) }} gal</td>
                            <td class="px-6 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-black {{ $purchase->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($purchase->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">{{ match($purchase->status) {'approved' => 'Aprobada', 'rejected' => 'Rechazada', default => 'Borrador'} }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-10 text-center text-sm text-slate-500">No hay recepciones en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <footer class="rounded-2xl border border-blue-100 bg-blue-50 p-4 text-xs leading-5 text-blue-900">
        <strong>Cómo interpretar este reporte:</strong> el índice resume controles disponibles, no sustituye inspecciones técnicas ni contables. Una pérdida potencial combina diferencias físicas, despacho, recepción, ajustes y caja; confirme la causa y conserve evidencia antes de tomar medidas.
    </footer>
</div>
@endsection
