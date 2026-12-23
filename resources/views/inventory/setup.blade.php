@extends('layouts.app')

@section('title', 'Configuración inicial del tanque · GLP Control')
@section('heading', 'Configuración inicial del tanque')

@section('content')
<div class="mx-auto max-w-4xl">
    <section class="rounded-3xl border border-amber-200 bg-amber-50 p-6 text-amber-950 shadow-sm">
        <p class="text-xs font-black uppercase tracking-widest text-amber-700">Configuración requerida</p>
        <h1 class="mt-2 text-3xl font-black">Registre el tanque real de {{ $station?->name ?? 'la estación' }}</h1>
        <p class="mt-3 text-sm leading-6">Compras e inventario permanecerán bloqueados hasta registrar las capacidades reales. No use valores estimados: consulte la placa del fabricante y los límites operativos aprobados.</p>
    </section>

    @if(isset($tankGauge))
        <div class="mt-5">
            <x-tank-gauge :gauge="$tankGauge" variant="compact" />
        </div>
    @endif

    @if ($errors->any())
        <div class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    @can('inventory.settings_update')
        <form method="post" action="{{ route('inventory.tank.store') }}" class="mt-6 grid gap-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-2">
            @csrf
            <label>Código del tanque<input name="code" maxlength="30" value="{{ old('code', 'TK-01') }}" placeholder="Ej. TK-01" required></label>
            <label>Nombre<input name="name" maxlength="255" value="{{ old('name', 'Tanque principal') }}" required></label>
            <label>Número de serie<input name="serial_number" maxlength="100" value="{{ old('serial_number') }}"></label>
            <label>Fabricante<input name="manufacturer" maxlength="255" value="{{ old('manufacturer') }}"></label>
            <label>Modelo<input name="model" maxlength="255" value="{{ old('model') }}"></label>
            <div></div>
            <label>Capacidad nominal del fabricante (galones)<input type="number" name="nominal_capacity_gallons" min="0.0001" step="0.0001" value="{{ old('nominal_capacity_gallons') }}" placeholder="Valor de la placa" required></label>
            <label>Capacidad operativa máxima (galones)<input type="number" name="operational_capacity_gallons" min="0.0001" step="0.0001" value="{{ old('operational_capacity_gallons') }}" placeholder="No puede superar la nominal" required></label>
            <label>Reserva mínima (galones)<input type="number" name="minimum_reserve_gallons" min="0" step="0.0001" value="{{ old('minimum_reserve_gallons', 0) }}" placeholder="Nivel de alerta y protección" required></label>
            <div class="rounded-2xl bg-blue-50 p-4 text-sm leading-6 text-blue-950"><b>Importante:</b> crear el tanque no inventa existencias. Después deberá registrar una lectura física observada o aprobar una compra para alimentar el inventario.</div>
            <div class="md:col-span-2"><button class="w-full rounded-xl bg-blue-700 px-5 py-3 font-black text-white">Guardar tanque y habilitar operación</button></div>
        </form>
    @else
        <div class="mt-6 rounded-2xl border border-red-200 bg-red-50 p-5 text-sm text-red-900">Su rol no puede configurar el tanque. Solicite el permiso <code>inventory.settings_update</code> al propietario.</div>
    @endcan
</div>
@endsection
