@extends('layouts.app')

@section('title', 'Inventario · GLP Control')
@section('heading', 'Inventario y tanque')

@section('content')
@php
    $latestReading = $readings->first();
    $physical = (float) ($latestReading?->volume_gallons ?? 0);
    $theoreticalValue = (float) $theoretical;
    $reorderPoint = (float) ($replenishment['reorder_point_gallons'] ?? 0);
    $inventoryStatus = $replenishment['status'] ?? 'normal';
    $difference = $latestReading ? (float) ($latestReading->difference_gallons ?? ($physical - $theoreticalValue)) : null;
    $level = $replenishment['level_percent'] ?? ($tank->operational_capacity_gallons > 0 ? max(0, min(100, ($theoreticalValue / (float) $tank->operational_capacity_gallons) * 100)) : 0);
    $reserve = (float) $tank->minimum_reserve_gallons;
    $saleable = max(0, $theoreticalValue - $reserve);
    $atReserve = $inventoryStatus === 'critical';
    $nearReserve = $inventoryStatus === 'low';
@endphp

<style nonce="{{ $cspNonce ?? '' }}">#inventory-tank-level { height: {{ round($level, 4) }}%; }</style>

<div class="mb-7 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Existencias y conciliación</p><h1 class="mt-1 text-3xl font-black">Estado del inventario</h1><p class="mt-2 text-sm text-slate-500">Las compras recibidas, ventas y ajustes autorizados actualizan el inventario. Las lecturas manuales permiten verificar físicamente la existencia.</p></div>
    <a href="{{ route('purchases.index') }}" class="rounded-xl bg-blue-600 px-4 py-3 text-center text-sm font-bold text-white">Registrar compra</a>
</div>

@if (session('status'))
    <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">✓ {{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="mb-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
@endif

@if($atReserve)
    <div class="mb-5 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900"><p class="font-black">Alerta de compra: inventario en reserva mínima</p><p class="mt-1 text-sm">Quedan {{ number_format($theoreticalValue,4) }} galones y la reserva está configurada en {{ number_format($reserve,4) }}. El punto de venta no permitirá consumir este colchón; registre una compra recibida para continuar vendiendo.</p></div>
@elseif($nearReserve)
    <div class="mb-5 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900"><p class="font-black">Inventario próximo a la reserva</p><p class="mt-1 text-sm">Disponible para vender: {{ number_format($saleable,4) }} galones. Conviene programar la próxima compra.</p></div>
@endif

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <article class="rounded-2xl border border-blue-200 bg-blue-50 p-5"><p class="text-xs font-bold uppercase text-blue-700">Inventario actual</p><p class="mt-2 text-3xl font-black text-blue-950">{{ number_format($theoreticalValue, 4) }}</p><p class="text-xs text-blue-700">Compras recibidas − ventas ± ajustes autorizados</p></article>
    <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5"><p class="text-xs font-bold uppercase text-emerald-700">Inventario físico</p><p class="mt-2 text-3xl font-black text-emerald-950">{{ $latestReading ? number_format($physical, 4) : 'Sin lectura' }}</p><p class="text-xs text-emerald-700">Última verificación manual</p></article>
    <article class="rounded-2xl border {{ $difference !== null && abs($difference) > 0.01 ? 'border-red-200 bg-red-50' : 'border-slate-200 bg-white' }} p-5"><p class="text-xs font-bold uppercase text-slate-500">Diferencia</p><p class="mt-2 text-3xl font-black {{ $difference !== null && $difference < 0 ? 'text-red-700' : 'text-slate-900' }}">{{ $difference !== null ? number_format($difference, 4) : 'Pendiente' }}</p><p class="text-xs text-slate-500">Lectura física menos inventario registrado</p></article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs font-bold uppercase text-slate-500">Costo promedio</p><p class="mt-2 text-3xl font-black">RD$ {{ number_format((float) $tank->average_cost_per_gallon, 4) }}</p><p class="text-xs text-slate-500">Por galón disponible</p></article>
</div>

<section class="mt-6 grid gap-6 rounded-3xl border border-violet-200 bg-gradient-to-br from-white via-violet-50 to-slate-100 p-6 shadow-sm lg:grid-cols-[1fr_420px] lg:items-center">
    <div><p class="text-xs font-bold uppercase tracking-widest text-violet-700">Control de abastecimiento</p><h2 class="mt-1 text-xl font-black">Reserva mínima del tanque</h2><p class="mt-2 text-sm text-slate-600">Es el volumen que el punto de venta no debe consumir. Cuando el inventario se aproxima o llega a este valor, el sistema avisa que debe realizar una compra.</p><div class="mt-4 flex flex-wrap gap-3"><span class="rounded-full bg-white px-3 py-2 text-sm font-bold text-slate-700">Reserva: {{ number_format($reserve,4) }} gal</span><span class="rounded-full bg-white px-3 py-2 text-sm font-bold text-slate-700">Disponible para vender: {{ number_format($saleable,4) }} gal</span><span class="rounded-full bg-white px-3 py-2 text-sm font-bold text-slate-700">Capacidad: {{ number_format((float)$tank->operational_capacity_gallons,4) }} gal</span></div></div>
    @can('inventory.settings_update')
    <form method="post" action="{{ route('inventory.tank.settings.update') }}" class="space-y-4 rounded-2xl border border-violet-200 bg-white p-5">@csrf @method('PUT')<input type="hidden" name="tank_id" value="{{ $tank->id }}"><label>Capacidad nominal del fabricante<input name="nominal_capacity_gallons" type="number" min="0.0001" step="0.0001" value="{{ old('nominal_capacity_gallons',$tank->nominal_capacity_gallons) }}" placeholder="Ej. 10000.0000" required></label><label>Capacidad operativa máxima<input name="operational_capacity_gallons" type="number" min="0.0001" step="0.0001" value="{{ old('operational_capacity_gallons',$tank->operational_capacity_gallons) }}" placeholder="Ej. 8500.0000" required></label><label>Reserva mínima y alerta<input name="minimum_reserve_gallons" type="number" min="0" step="0.0001" value="{{ old('minimum_reserve_gallons',$tank->minimum_reserve_gallons) }}" placeholder="Ej. 500.0000" required></label><div class="rounded-xl bg-violet-50 p-3 text-xs text-violet-900"><b>Protección:</b> la capacidad operativa no puede superar la nominal ni quedar por debajo del inventario o la última lectura física.</div><button class="w-full rounded-xl bg-violet-700 px-4 py-3 font-bold text-white">Guardar capacidad y reserva</button></form>
    @endif
</section>

<div class="mt-6 rounded-2xl border border-blue-200 bg-blue-50 p-5 text-sm text-blue-950">
    <p class="font-black">Punto de pedido automático: {{ number_format($reorderPoint, 4) }} galones</p>
    <p class="mt-1">La alerta se activa cuando el inventario llega a este nivel. Se calcula usando el mayor valor entre el 25% de la capacidad operativa y el 125% de la reserva mínima.</p>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-[1.3fr_1fr]">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex justify-between"><div><h2 class="text-lg font-black">{{ $tank->name }}</h2><p class="text-sm text-slate-500">{{ $tank->code }} · Capacidad operativa {{ number_format((float) $tank->operational_capacity_gallons, 0) }} gal</p></div><span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">Actualizado por operaciones</span></div>
        <div class="relative mx-auto my-10 max-w-xl px-8 pb-8"><div class="absolute bottom-0 left-1/4 h-7 w-11 rounded-b-lg bg-slate-500"></div><div class="absolute bottom-0 right-1/4 h-7 w-11 rounded-b-lg bg-slate-500"></div><div class="relative h-48 overflow-hidden rounded-[6rem] border-[9px] border-slate-500 bg-gradient-to-b from-slate-200 to-slate-400 shadow-[inset_0_6px_18px_rgba(15,23,42,.28)]"><div id="inventory-tank-level" class="absolute bottom-0 left-0 right-0 bg-gradient-to-b from-emerald-300 via-emerald-500 to-emerald-800 transition-all"></div><div class="absolute inset-0 flex flex-col items-center justify-center text-white drop-shadow-lg"><span class="text-4xl font-black">{{ number_format($level, 1) }}%</span><span class="text-lg font-black">{{ number_format($theoreticalValue, 2) }} gal</span><span class="text-xs font-bold uppercase tracking-widest">inventario actual</span></div></div></div>
        <p class="text-center text-xs text-slate-400">Estimación dinámica basada en compras, ventas y ajustes registrados.</p>
    </section>

    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-6 shadow-sm"><h2 class="text-lg font-black text-amber-950">Verificar existencia física</h2><p class="mt-1 text-sm text-amber-800">Ingrese únicamente los galones observados en el medidor. El porcentaje se calcula automáticamente.</p><form class="mt-5 space-y-4" method="post" action="{{ route('inventory.readings.store') }}">@csrf<input type="hidden" name="tank_id" value="{{ $tank->id }}"><label>Fecha y hora<input type="datetime-local" name="measured_at" value="{{ now()->format('Y-m-d\TH:i') }}" required></label><label>Galones observados<input type="number" name="volume_gallons" min="0" max="{{ $tank->operational_capacity_gallons }}" step="0.0001" placeholder="Ej. 1500.0000" required></label><label>Observación<textarea name="observation" rows="3" placeholder="Ej. Lectura tomada directamente del medidor" required></textarea></label><button class="w-full rounded-xl bg-amber-700 px-4 py-3 font-bold text-white">Guardar lectura física</button></form></section>
</div>

<section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 px-6 py-5"><h2 class="font-black">Movimientos del inventario</h2><p class="mt-1 text-xs text-slate-500">Entradas provenientes de compras aprobadas y demás operaciones autorizadas.</p></div><div class="overflow-x-auto"><table class="min-w-full" data-responsive-table><thead class="bg-slate-50"><tr><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Fecha</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Tipo</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Galones</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Detalle</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($movements as $movement)@php($movementLabel = ['purchase_receipt'=>'Compra recibida','sale'=>'Venta de GLP','sale_void'=>'Anulación de venta','authorized_adjustment'=>'Ajuste autorizado'][$movement->type] ?? ucfirst(str_replace('_',' ',$movement->type)))<tr><td class="px-5 py-4 text-sm">{{ $movement->created_at->format('d/m/Y H:i') }}</td><td class="px-5 py-4 text-sm font-semibold">{{ $movementLabel }}</td><td class="px-5 py-4 font-bold {{ (float) $movement->quantity_gallons >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ (float) $movement->quantity_gallons > 0 ? '+' : '' }}{{ number_format((float) $movement->quantity_gallons, 4) }}</td><td class="px-5 py-4 text-sm text-slate-500">{{ $movement->observation }}</td></tr>@empty<tr><td colspan="4" class="px-5 py-10 text-center text-sm text-slate-500">No existen movimientos. Confirme una compra para alimentar el inventario.</td></tr>@endforelse</tbody></table></div></section>

<section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 px-6 py-5"><h2 class="font-black">Historial de lecturas físicas</h2></div><div class="overflow-x-auto"><table class="min-w-full" data-responsive-table><thead class="bg-slate-50"><tr><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Fecha</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Galones</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Porcentaje</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Responsable</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($readings as $reading)<tr><td class="px-5 py-4 text-sm">{{ $reading->measured_at->format('d/m/Y H:i') }}</td><td class="px-5 py-4 font-bold">{{ number_format((float) $reading->volume_gallons, 4) }}</td><td class="px-5 py-4 text-sm">{{ number_format((float) $reading->level_percent, 2) }}%</td><td class="px-5 py-4 text-sm">{{ $reading->user?->name ?? '—' }}</td></tr>@empty<tr><td colspan="4" class="px-5 py-10 text-center text-sm text-slate-500">No hay lecturas físicas registradas.</td></tr>@endforelse</tbody></table></div></section>
@endsection
