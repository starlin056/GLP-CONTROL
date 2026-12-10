@extends('layouts.app')

@section('title', 'Compras de GLP · GLP Control')
@section('heading', 'Compras y recepción de GLP')

@section('content')
<div class="mb-7 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
    <div>
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Trazabilidad de suministro</p>
        <h1 class="mt-1 text-3xl font-black">Compras de GLP</h1>
        <p class="mt-2 max-w-3xl text-sm text-slate-500">Registre la llegada del camión, adjunte la factura y confirme la recepción para actualizar el inventario.</p>
    </div>
    <a href="{{ route('inventory.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-center text-sm font-bold text-slate-700">Ver inventario</a>
</div>

@if (session('status'))
    <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">✓ {{ session('status') }}</div>
@endif

@if ($errors->any())
    <div class="mb-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
@endif

@include('purchases.partials.form')
@include('purchases.partials.list')
@include('purchases.partials.edit-modal')
@endsection
