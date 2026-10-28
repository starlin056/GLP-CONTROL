@extends('layouts.app')

@section('title', 'Panel principal · GLP Control')
@section('heading', 'Panel principal')

@section('content')
@php
    $theoreticalValue = (float) $theoretical;
    $capacity = (float) ($tank?->operational_capacity_gallons ?? 0);
    $level = $capacity > 0 ? max(0, min(100, ($theoreticalValue / $capacity) * 100)) : 0;
    $physical = $reading ? (float) $reading->volume_gallons : null;
    $difference = $reading ? (float) ($reading->difference_gallons ?? ($physical - $theoreticalValue)) : null;
    $reserve = (float) ($tank?->minimum_reserve_gallons ?? 0);
    $saleable = max(0, $theoreticalValue - $reserve);
    $atReserve = $theoreticalValue <= $reserve;
    $nearReserve = !$atReserve && $reserve > 0 && $theoreticalValue <= ($reserve * 1.25);
@endphp

<style nonce="{{ $cspNonce ?? '' }}">#dashboard-tank-level { height: {{ round($level, 4) }}%; }</style>

<div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Operación actual</p><h1 class="mt-1 text-3xl font-black">Resumen de {{ $station?->name ?? 'la estación' }}</h1></div>@can('sales.view')<a class="rounded-xl bg-blue-600 px-4 py-3 text-center text-sm font-bold text-white" href="{{ route('sales.index') }}">+ Nueva venta</a>@endcan</div>

<!-- Novedades / Updates Banner (Visible solo por 24 horas por versión o hasta descartar) -->
<div id="dashboard-updates-banner" class="mb-6 rounded-2xl border border-indigo-200 bg-gradient-to-r from-blue-50 via-indigo-50/60 to-slate-50 p-5 text-slate-900 shadow-xs">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div class="flex items-start gap-3.5">
            <div class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-indigo-600 text-white shadow-xs text-xl">
                🚀
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider">
                        <svg class="w-3 h-3 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                        Nuevas Funciones Listas
                    </span>
                    <span class="rounded-full bg-indigo-100 text-indigo-800 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold">
                        v{{ config('app.version') }}
                    </span>
                    <span class="text-[10px] text-slate-400 font-medium">· Visible por 24h</span>
                </div>
                <h3 class="mt-1.5 font-black text-lg text-slate-900">
                    ¡Novedades en GLP Control - Nuevas Funciones Disponibles!
                </h3>
                <p class="mt-1 text-sm text-slate-600 leading-relaxed">
                    Hemos liberado importantes innovaciones diseñadas para acelerar la operación diaria y cumplir las normativas fiscales de su estación:
                </p>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <div class="rounded-xl border border-indigo-200 bg-white p-3 shadow-2xs">
                        <div class="flex items-center gap-1.5 font-bold text-xs text-slate-900">
                            <span class="rounded-full bg-indigo-600 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wider text-white">Prioridad</span>
                            Facturación e-CF DGII
                        </div>
                        <p class="mt-1 text-[11px] text-slate-500 leading-normal">
                            Comprobantes E31, E32 y notas E34, carga de certificado digital .p12 y certificación oficial DGII.
                        </p>
                    </div>
                    <div class="rounded-xl border border-indigo-200 bg-white p-3 shadow-2xs">
                        <div class="flex items-center gap-1.5 font-bold text-xs text-slate-900">
                            <span class="rounded-full bg-indigo-600 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wider text-white">Prioridad</span>
                            Buscador Global (Ctrl+K)
                        </div>
                        <p class="mt-1 text-[11px] text-slate-500 leading-normal">
                            Búsqueda instantánea de clientes por RNC, facturas, ventas históricas, turnos y dispensadores.
                        </p>
                    </div>
                </div>
                <p class="mt-3 text-[11px] leading-relaxed text-slate-600">
                    <span class="font-bold text-slate-800">También en esta versión:</span>
                    cotizaciones de gas propano en el punto de venta, con precio de venta, descuento en % e ITBIS.
                    <span class="font-semibold">Diseño Responsivo y PWA</span> ·
                    <span class="font-semibold">Consulta de RNC DGII</span> ·
                    <span class="font-semibold">Cobro mensual de 30 días</span>.
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-600">
                    <span class="inline-flex items-center gap-1.5 font-medium">
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                        <strong>En desarrollo activo:</strong> Delivery de cilindros a domicilio y canal web de ventas en línea 24/7.
                    </span>
                </div>
            </div>
        </div>
        <div class="flex sm:flex-col items-center sm:items-end gap-2 shrink-0">
            <button type="button" class="open-system-updates-btn inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-indigo-700 transition cursor-pointer">
                Ver Detalles y Novedades →
            </button>
            <button id="dismiss-dashboard-banner" type="button" class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white/90 px-3 py-1.5 text-xs font-semibold text-slate-600 shadow-2xs hover:bg-white hover:text-slate-900 transition cursor-pointer" title="Ocultar este aviso del panel operativo">
                ✕ Ocultar aviso
            </button>
        </div>
    </div>
</div>
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const banner = document.getElementById('dashboard-updates-banner');
    if (!banner) return;
    const version = '{{ config('app.version') }}';
    const firstSeenKey = 'glp_control_banner_first_seen_' + version;
    const dismissedKey = 'glp_control_banner_dismissed_' + version;
    const now = Date.now();
    const twentyFourHours = 24 * 60 * 60 * 1000;

    // Si ya fue descartado manualmente por el usuario en esta versión, ocultar de inmediato
    if (localStorage.getItem(dismissedKey)) {
        banner.classList.add('hidden');
        return;
    }

    // Comprobar si ya transcurrieron más de 24 horas desde que se mostró por primera vez
    const firstSeen = parseInt(localStorage.getItem(firstSeenKey) || '0', 10);
    if (!firstSeen) {
        localStorage.setItem(firstSeenKey, now.toString());
    } else if (now - firstSeen >= twentyFourHours) {
        banner.classList.add('hidden');
        return;
    }

    // Botón para descartar el aviso en cualquier momento
    const dismissBtn = document.getElementById('dismiss-dashboard-banner');
    if (dismissBtn) {
        dismissBtn.addEventListener('click', () => {
            localStorage.setItem(dismissedKey, 'true');
            banner.classList.add('hidden');
        });
    }
})();
</script>

@if($atReserve)
<div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center"><div><p class="font-black">Alerta de compra: inventario en reserva</p><p class="mt-1 text-sm">Inventario {{ number_format($theoreticalValue,4) }} gal · Reserva {{ number_format($reserve,4) }} gal. Registre una nueva compra.</p></div><a href="{{ route('inventory.index') }}" class="rounded-xl bg-red-700 px-4 py-2.5 text-center text-sm font-bold text-white">Ver y configurar reserva</a></div>
@elseif($nearReserve)
<div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900 sm:flex-row sm:items-center"><div><p class="font-black">Inventario próximo a la reserva</p><p class="mt-1 text-sm">Quedan {{ number_format($saleable,4) }} galones disponibles para vender. Programe la compra.</p></div><a href="{{ route('purchases.index') }}" class="rounded-xl bg-amber-700 px-4 py-2.5 text-center text-sm font-bold text-white">Registrar compra</a></div>
@endif

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Ventas de hoy</p><p class="mt-2 text-2xl font-black">RD$ {{ number_format($todaySalesTotal,2) }}</p><p class="text-xs text-slate-500">{{ $todaySalesCount }} operaciones · {{ number_format($todaySalesGallons,4) }} galones</p></article>
    <article class="rounded-2xl border border-blue-200 bg-blue-50 p-5"><p class="text-sm text-blue-700">Inventario actual</p><p class="mt-2 text-2xl font-black text-blue-950">{{ number_format($theoreticalValue, 2) }} gal</p><p class="text-xs text-blue-700">Actualizado con compras, ventas y ajustes</p></article>
    <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5"><p class="text-sm text-emerald-700">Última lectura física</p><p class="mt-2 text-2xl font-black text-emerald-950">{{ $physical !== null ? number_format($physical, 2).' gal' : 'Sin inspección' }}</p><p class="text-xs text-emerald-700">{{ $reading ? $reading->measured_at->format('d/m/Y H:i') : 'Registre cuando haga la ronda' }}</p></article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Diferencia conciliada</p><p class="mt-2 text-2xl font-black {{ $difference !== null && $difference < 0 ? 'text-red-600' : '' }}">{{ $difference !== null ? number_format($difference, 2).' gal' : 'Pendiente' }}</p><p class="text-xs text-slate-400">Lectura física menos inventario registrado</p></article>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-[1.4fr_1fr]">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><div class="flex items-start justify-between"><div><h2 class="text-lg font-black">Tanque principal</h2><p class="mt-1 text-sm text-slate-500">{{ $tank?->code ?? 'Sin configurar' }} · Capacidad {{ number_format($capacity, 0) }} gal</p></div><span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">Actualizado por operaciones</span></div><div class="relative mx-auto mt-12 max-w-2xl px-7 pb-10"><div class="absolute bottom-0 left-[24%] h-9 w-12 rounded-b-lg bg-slate-500"></div><div class="absolute bottom-0 right-[24%] h-9 w-12 rounded-b-lg bg-slate-500"></div><div class="relative h-52 overflow-hidden rounded-[6rem] border-[9px] border-slate-500 bg-gradient-to-b from-slate-200 via-slate-300 to-slate-400 shadow-[inset_0_8px_18px_rgba(15,23,42,.3)]"><div id="dashboard-tank-level" class="absolute bottom-0 left-0 right-0 bg-gradient-to-b from-emerald-300 via-emerald-500 to-emerald-800 transition-all"></div><div class="absolute inset-0 flex flex-col items-center justify-center text-white drop-shadow-lg"><span class="text-4xl font-black">{{ number_format($level, 1) }}%</span><span class="text-xl font-black">{{ number_format($theoreticalValue, 2) }} gal</span><span class="text-xs font-bold uppercase tracking-widest">inventario actual</span></div></div></div><p class="text-center text-xs text-slate-400">Nivel actual según las compras recibidas, ventas y ajustes registrados.</p><div class="mt-5 text-center"><a class="inline-block rounded-xl bg-blue-50 px-4 py-2.5 text-sm font-bold text-blue-700" href="{{ route('inventory.index') }}">Ver inventario y conciliación →</a></div></section>
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="text-lg font-black">Dispensadores</h2><div class="mt-4 space-y-3">@forelse ($tank?->dispensers ?? [] as $dispenser)<div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-3"><span class="font-semibold">{{ $dispenser->code }}</span><span class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-bold text-emerald-700">{{ ucfirst($dispenser->status) }}</span></div>@empty<p class="text-sm text-slate-500">No hay dispensadores configurados.</p>@endforelse</div></section>
</div>
@endsection
