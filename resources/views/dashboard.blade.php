@extends('layouts.app')

@section('title', 'Panel principal · GLP Control')
@section('heading', 'Panel principal')

@section('content')
@php
    $theoreticalValue = (float) ($tankGauge['current_gallons'] ?? $theoretical);
    $physical = $tankGauge['physical_gallons'] ?? ($reading ? (float) $reading->volume_gallons : null);
    $difference = $tankGauge['difference_gallons'] ?? ($reading ? (float) ($reading->difference_gallons ?? ($physical - $theoreticalValue)) : null);
    $reserve = (float) ($tankGauge['minimum_reserve_gallons'] ?? ($tank?->minimum_reserve_gallons ?? 0));
    $reorderPoint = (float) ($tankGauge['reorder_point_gallons'] ?? 0);
    $saleable = (float) ($tankGauge['saleable_gallons'] ?? max(0, $theoreticalValue - $reserve));
    $tankStatus = $tankGauge['status'] ?? 'unconfigured';
    $isConfigured = (bool) ($tankGauge['is_configured'] ?? false);
@endphp

<x-page-header
    eyebrow="Operación actual"
    :title="'Resumen de '.($station?->name ?? 'la estación')"
>
    <x-slot:actions>
        @can('cash.view')
            <a class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-2xs transition hover:bg-slate-50" href="{{ route('cash.index') }}">Turnos y caja</a>
        @endcan
        @can('sales.view')
            <a class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-2.5 text-center text-sm font-bold text-white shadow-xs transition hover:bg-blue-700" href="{{ route('sales.index') }}">+ Nueva venta</a>
        @endcan
    </x-slot:actions>
</x-page-header>

@if(!$isConfigured)
    <div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-slate-300 bg-slate-100 p-5 text-slate-900 sm:flex-row sm:items-center" role="status">
        <div>
            <p class="font-black">Tanque principal sin configurar</p>
            <p class="mt-1 text-sm text-slate-600">Registre capacidad operativa y reserva mínima antes de iniciar operaciones de inventario y ventas.</p>
        </div>
        @can('inventory.view')
            <a href="{{ route('inventory.index') }}" class="shrink-0 rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-bold text-white">Configurar tanque</a>
        @endcan
    </div>
@elseif($tankStatus === 'critical')
    <div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center" role="alert">
        <div>
            <p class="font-black">Alerta de compra: {{ ($tankGauge['is_empty'] ?? false) ? 'tanque vacío' : 'reserva alcanzada' }}</p>
            <p class="mt-1 text-sm">Inventario {{ number_format($theoreticalValue, 4) }} gal · Reserva {{ number_format($reserve, 4) }} gal. Registre una nueva compra.</p>
        </div>
        @can('inventory.view')
            <a href="{{ route('inventory.index') }}" class="shrink-0 rounded-xl bg-red-700 px-4 py-2.5 text-center text-sm font-bold text-white">Ver y configurar reserva</a>
        @endcan
    </div>
@elseif($tankStatus === 'low')
    <div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900 sm:flex-row sm:items-center" role="status">
        <div>
            <p class="font-black">Reponer pronto: punto de pedido alcanzado ({{ number_format($reorderPoint, 0) }} gal)</p>
            <p class="mt-1 text-sm">Quedan {{ number_format($saleable, 4) }} galones disponibles para vender. Programe la compra.</p>
        </div>
        @can('purchases.view')
            <a href="{{ route('purchases.index') }}" class="shrink-0 rounded-xl bg-amber-700 px-4 py-2.5 text-center text-sm font-bold text-white">Registrar compra</a>
        @endcan
    </div>
@endif

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Ventas de hoy</p><p class="mt-2 text-2xl font-black">RD$ {{ number_format($todaySalesTotal, 2) }}</p><p class="text-xs text-slate-500">{{ $todaySalesCount }} operaciones · {{ number_format($todaySalesGallons, 4) }} galones</p></article>
    <article class="rounded-2xl border border-blue-200 bg-blue-50 p-5"><p class="text-sm text-blue-700">Inventario actual</p><p class="mt-2 text-2xl font-black text-blue-950">{{ $isConfigured ? number_format($theoreticalValue, 2).' gal' : 'Sin configurar' }}</p><p class="text-xs text-blue-700">Actualizado con compras, ventas y ajustes</p></article>
    <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5"><p class="text-sm text-emerald-700">Última lectura física</p><p class="mt-2 text-2xl font-black text-emerald-950">{{ $physical !== null ? number_format($physical, 2).' gal' : 'Sin lectura física' }}</p><p class="text-xs text-emerald-700">{{ $reading ? $reading->measured_at->format('d/m/Y H:i') : 'Registre cuando haga la ronda' }}</p></article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Diferencia conciliada</p><p class="mt-2 text-2xl font-black {{ $difference !== null && $difference < 0 ? 'text-red-600' : '' }}">{{ $difference !== null ? number_format($difference, 2).' gal' : 'Pendiente' }}</p><p class="text-xs text-slate-400">Lectura física menos inventario registrado</p></article>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-[1.4fr_1fr]">
    <x-tank-gauge
        :gauge="$tankGauge"
        variant="full"
        :cta-url="auth()->user()->can('inventory.view') ? route('inventory.index') : null"
        cta-label="Ver inventario y conciliación →"
    />
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-black">Dispensadores</h2>
        <div class="mt-4 space-y-3">
            @forelse ($tank?->dispensers ?? [] as $dispenser)
                <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-3">
                    <span class="font-semibold">{{ $dispenser->code }}</span>
                    <span class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-bold text-emerald-700">{{ ucfirst($dispenser->status) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">No hay dispensadores configurados.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
