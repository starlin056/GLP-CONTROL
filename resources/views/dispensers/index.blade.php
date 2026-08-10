@extends('layouts.app')
@section('title', 'Dispensadores · GLP Control')
@section('heading', 'Dispensadores')
@section('content')
<div class="mb-7 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
    <div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Control de despacho</p><h1 class="mt-1 text-3xl font-black">Mangueras dispensadoras</h1><p class="mt-2 text-sm text-slate-500">Registre las mangueras reales, sus totalizadores y vigencia de calibración.</p></div>
    <a href="{{ route('cash.index') }}" class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Abrir turno y registrar lecturas →</a>
</div>

@if(session('status'))<div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><p class="font-bold">Revise la información:</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@can('dispensers.manage')
<details class="mb-6 overflow-hidden rounded-3xl border border-violet-200 bg-white shadow-sm" {{ $dispensers->isEmpty() || $errors->any() ? 'open' : '' }}>
    <summary class="cursor-pointer bg-violet-50 px-6 py-5 font-black text-violet-800">+ Crear manguera dispensadora</summary>
    @if($tanks->isEmpty())
        <div class="border-t border-violet-100 p-6 text-sm text-amber-900">Primero debe <a href="{{ route('inventory.index') }}" class="font-black text-blue-700 underline">configurar el tanque de la estación</a>.</div>
    @else
        <form method="post" action="{{ route('dispensers.store') }}" class="grid gap-4 border-t border-violet-100 p-6 md:grid-cols-2 xl:grid-cols-4">@csrf
            <label>Tanque<select name="tank_id" required>@foreach($tanks as $tank)<option value="{{ $tank->id }}" @selected(old('tank_id') == $tank->id)>{{ $tank->code }} · {{ $tank->name }}</option>@endforeach</select></label>
            <label>Código de manguera<input name="code" maxlength="30" value="{{ old('code') }}" placeholder="Ej. M-01" required></label>
            <label>Marca<input name="brand" maxlength="100" value="{{ old('brand') }}" placeholder="Ej. Gilbarco"></label>
            <label>Modelo<input name="model" maxlength="100" value="{{ old('model') }}" placeholder="Ej. Encore 700"></label>
            <label>Número de serie<input name="serial_number" maxlength="100" value="{{ old('serial_number') }}"></label>
            <label>Totalizador inicial observado<input name="current_totalizer_gallons" type="number" min="0" step="0.0001" value="{{ old('current_totalizer_gallons', 0) }}" required></label>
            <label>Última calibración<input name="last_calibrated_at" type="date" value="{{ old('last_calibrated_at') }}"></label>
            <label>Próxima calibración<input name="calibration_due_at" type="date" value="{{ old('calibration_due_at') }}"></label>
            <label>Estado<select name="status" required><option value="available" @selected(old('status', 'available') === 'available')>Disponible</option><option value="maintenance" @selected(old('status') === 'maintenance')>En mantenimiento</option><option value="out_of_service" @selected(old('status') === 'out_of_service')>Fuera de servicio</option></select></label>
            <div class="rounded-xl bg-violet-50 p-3 text-xs leading-5 text-violet-900 md:col-span-2"><b>Dato crítico:</b> copie el totalizador mostrado físicamente. Después de crear la manguera no podrá reducirlo mediante una edición normal.</div>
            <button class="rounded-xl bg-violet-700 px-5 py-3 font-black text-white md:col-span-2 xl:col-span-1">Crear manguera</button>
        </form>
    @endif
</details>
@endcan

<section class="mb-6 rounded-3xl border border-blue-200 bg-gradient-to-br from-white via-blue-50 to-slate-100 p-6 shadow-sm">
    <div class="grid gap-6 lg:grid-cols-[1fr_440px] lg:items-end">
        <div><p class="text-xs font-bold uppercase tracking-widest text-blue-700">Precio vigente</p><p class="mt-2 text-4xl font-black text-slate-950">{{ $station->sale_price_per_gallon ? 'RD$ '.number_format((float)$station->sale_price_per_gallon, 4) : 'Pendiente' }}</p><p class="mt-2 max-w-2xl text-sm text-slate-600">Este precio se aplica automáticamente en el punto de venta. El cajero no puede modificarlo durante una venta.</p></div>
        @can('dispensers.pricing_update')
        <form method="post" action="{{ route('dispensers.pricing.update') }}" class="grid gap-4 rounded-2xl border border-blue-200 bg-white p-5 sm:grid-cols-2">@csrf @method('PUT')
            <label>Precio por galón (RD$)<input name="sale_price_per_gallon" type="number" min="0.0001" step="0.0001" value="{{ old('sale_price_per_gallon', $station->sale_price_per_gallon) }}" placeholder="Ej. 147.5000" required></label>
            <label>Impuesto incluido (%)<input name="sale_tax_rate" type="number" min="0" max="100" step="0.01" value="{{ old('sale_tax_rate', $station->sale_tax_rate ?? 0) }}" placeholder="Ej. 0.00" required></label>
            <button class="rounded-xl bg-blue-600 px-4 py-3 text-sm font-bold text-white sm:col-span-2">Guardar precio vigente</button>
        </form>
        @endif
    </div>
</section>

<div class="grid gap-5 xl:grid-cols-2">
@if($dispensers->isEmpty())
    <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500 xl:col-span-2">Todavía no hay mangueras registradas. Use el formulario superior con los datos reales del equipo.</div>
@endif
@foreach($dispensers as $dispenser)
    @php($latest = $dispenser->shiftReadings->first())
    @php($status = ['available'=>['Disponible','bg-emerald-50 text-emerald-700'],'maintenance'=>['En mantenimiento','bg-amber-50 text-amber-700'],'out_of_service'=>['Fuera de servicio','bg-red-50 text-red-700']][$dispenser->status] ?? [$dispenser->status,'bg-slate-100 text-slate-700'])
    <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 p-6">
            <div class="flex items-center gap-4"><span class="grid h-14 w-14 place-items-center rounded-2xl bg-slate-950 text-xl font-black text-white">{{ $dispenser->code }}</span><div><h2 class="text-xl font-black">Manguera {{ $dispenser->code }}</h2><p class="text-sm text-slate-500">Conectada a {{ $dispenser->tank->name }}</p></div></div>
            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $status[1] }}">{{ $status[0] }}</span>
        </div>
        <div class="grid grid-cols-2 gap-4 p-6 sm:grid-cols-4">
            <div><p class="text-xs font-bold uppercase text-slate-400">Totalizador</p><p class="mt-1 font-black">{{ number_format((float)$dispenser->current_totalizer_gallons, 4) }}</p></div>
            <div><p class="text-xs font-bold uppercase text-slate-400">Marca</p><p class="mt-1 font-semibold">{{ $dispenser->brand ?: 'Sin registrar' }}</p></div>
            <div><p class="text-xs font-bold uppercase text-slate-400">Última calibración</p><p class="mt-1 font-semibold">{{ $dispenser->last_calibrated_at?->format('d/m/Y') ?? 'Pendiente' }}</p></div>
            <div><p class="text-xs font-bold uppercase text-slate-400">Próximo vencimiento</p><p class="mt-1 font-semibold {{ $dispenser->calibration_due_at?->isPast() ? 'text-red-700' : '' }}">{{ $dispenser->calibration_due_at?->format('d/m/Y') ?? 'Pendiente' }}</p></div>
        </div>
        @if($latest)<div class="mx-6 mb-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">Último turno: apertura {{ number_format((float)$latest->opening_totalizer,4) }} @if($latest->closing_totalizer !== null) · cierre {{ number_format((float)$latest->closing_totalizer,4) }} · diferencia {{ number_format((float)$latest->difference_gallons,4) }} gal @else · pendiente de cierre @endif</div>@endif
        @can('dispensers.manage')
        <details class="border-t border-slate-100 bg-slate-50"><summary class="cursor-pointer px-6 py-4 text-sm font-bold text-blue-700">Editar datos técnicos y estado</summary>
            <form method="post" action="{{ route('dispensers.update', $dispenser) }}" class="grid gap-4 border-t border-slate-200 p-6 sm:grid-cols-2">@csrf @method('PUT')
                <label>Marca<input name="brand" value="{{ old('brand', $dispenser->brand) }}" placeholder="Ej. Gilbarco"></label>
                <label>Modelo<input name="model" value="{{ old('model', $dispenser->model) }}" placeholder="Ej. Encore 700"></label>
                <label>Número de serie<input name="serial_number" value="{{ old('serial_number', $dispenser->serial_number) }}" placeholder="Ej. GLP-D01-2026"></label>
                <label>Totalizador actual<input name="current_totalizer_gallons" type="number" min="0" step="0.0001" value="{{ old('current_totalizer_gallons', $dispenser->current_totalizer_gallons) }}" placeholder="Ej. 15420.2500" required></label>
                <label>Última calibración<input name="last_calibrated_at" type="date" value="{{ old('last_calibrated_at', $dispenser->last_calibrated_at?->format('Y-m-d')) }}"></label>
                <label>Próxima calibración<input name="calibration_due_at" type="date" value="{{ old('calibration_due_at', $dispenser->calibration_due_at?->format('Y-m-d')) }}"></label>
                <label>Estado<select name="status" required><option value="available" @selected($dispenser->status==='available')>Disponible</option><option value="maintenance" @selected($dispenser->status==='maintenance')>En mantenimiento</option><option value="out_of_service" @selected($dispenser->status==='out_of_service')>Fuera de servicio</option></select></label>
                <button class="self-end rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Guardar {{ $dispenser->code }}</button>
            </form>
        </details>
        @endif
    </article>
@endforeach
</div>
@endsection
