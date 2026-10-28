@extends('layouts.app')
@section('title', 'Cotizaciones')
@section('heading', 'Cotizaciones')
@section('content')
@php($statuses = ['draft' => 'Borrador', 'issued' => 'Emitida', 'sent' => 'Enviada', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'cancelled' => 'Cancelada', 'converted' => 'Convertida', 'expired' => 'Vencida'])
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Comercial</p>
        <h1 class="mt-1 text-3xl font-black text-slate-900">Cotizaciones</h1>
        <p class="mt-1 text-sm text-slate-500">El borrador no reserva inventario ni crea una cuenta por cobrar.</p>
    </div>
    @can('quotes.create')<a class="rounded-xl bg-blue-600 px-4 py-2.5 text-center text-sm font-bold text-white" href="{{ route('quotes.create') }}">Nueva cotización</a>@endcan
</div>
@if(session('status'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
<form method="get" class="mb-4 flex flex-wrap gap-2">
    <select name="status" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
        <option value="">Todos los estados</option>
        @foreach($statuses as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
    </select>
    <button class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Filtrar</button>
    @if(request('status'))<a href="{{ route('quotes.index') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-600">Limpiar</a>@endif
</form>
<section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm" data-responsive-table>
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Número</th><th class="px-5 py-3">Cliente</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3">Total</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($quotes as $quote)
                    <tr>
                        <td class="px-5 py-4 font-bold"><a class="text-slate-900 hover:text-blue-700" href="{{ route('quotes.show', $quote) }}">{{ $quote->number }}</a></td>
                        <td class="px-5 py-4">{{ $quote->customer->legal_name ?? 'Sin cliente' }}@if($quote->customer?->tax_id)<span class="block font-mono text-xs text-slate-500">{{ $quote->customer->tax_id }}</span>@endif</td>
                        <td class="px-5 py-4"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ $statuses[$quote->status] ?? $quote->status }}</span></td>
                        <td class="px-5 py-4 font-bold">RD$ {{ number_format((float) $quote->total, 2) }}</td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-10 text-slate-500" colspan="4">No hay cotizaciones en este estado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 p-4">{{ $quotes->links() }}</div>
</section>
@endsection
