@extends('layouts.app')
@section('title', 'Clientes · GLP Control')
@section('heading', 'Clientes')
@section('content')
<x-page-header
    eyebrow="Comercial"
    title="Clientes"
    description="El RNC o la cédula se consultan en la DGII antes de guardar la ficha."
/>
@if(session('status'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif

@can('customers.create')
<details class="mb-6 overflow-hidden rounded-3xl border border-blue-200 bg-white shadow-sm" {{ $errors->any() ? 'open' : '' }}>
    <summary class="cursor-pointer p-5 text-sm font-black text-blue-700">Registrar cliente</summary>
    <form method="post" action="{{ route('customers.store') }}" data-rnc-lookup data-rnc-url="{{ route('customers.rnc-lookup') }}" class="grid gap-4 border-t border-slate-100 bg-slate-50/40 p-6 md:grid-cols-3">
        @csrf
        <label class="text-sm font-semibold text-slate-700">Tipo
            <select name="type" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
                <option value="business" @selected(old('type', 'business') === 'business')>Empresa</option>
                <option value="individual" @selected(old('type') === 'individual')>Persona</option>
            </select>
        </label>
        <label class="text-sm font-semibold text-slate-700">RNC o cédula
            <input name="tax_id" value="{{ old('tax_id') }}" data-rnc-input class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm" placeholder="9 u 11 dígitos">
            <span data-rnc-status class="mt-1 block text-xs font-semibold text-slate-500">Al completar el número se consulta la DGII.</span>
        </label>
        <label class="text-sm font-semibold text-slate-700">Razón social
            <input name="legal_name" value="{{ old('legal_name') }}" data-rnc-legal required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Nombre comercial
            <input name="trade_name" value="{{ old('trade_name') }}" data-rnc-trade class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Correo
            <input type="email" name="email" value="{{ old('email') }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Teléfono
            <input name="phone" value="{{ old('phone') }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700 md:col-span-3">Sucursal principal
            <select name="primary_station_id" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
                <option value="">Sin sucursal principal</option>
                @foreach($stations as $station)<option value="{{ $station->id }}" @selected((string) old('primary_station_id') === (string) $station->id)>{{ $station->name }}</option>@endforeach
            </select>
        </label>
        @can('customers.manage_credit')
            <label class="text-sm font-semibold text-slate-700">Límite de crédito RD$
                <input type="number" inputmode="decimal" step="0.01" min="0" name="credit_limit" value="{{ old('credit_limit', 0) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
            </label>
            <label class="text-sm font-semibold text-slate-700">Días de crédito
                <input type="number" inputmode="numeric" min="0" name="credit_days" value="{{ old('credit_days', 0) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
            </label>
        @endcan
        <div class="md:col-span-3"><button type="submit" class="min-h-11 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">Guardar cliente</button></div>
    </form>
</details>
@endcan

<x-filter-bar
    :action="route('customers.index')"
    :reset-url="route('customers.index')"
    :active-filters="[['label' => 'Búsqueda', 'value' => request('search')]]"
    submit-label="Buscar"
    aria-label="Buscar clientes"
>
    <div class="min-w-0 sm:col-span-2">
        <label for="customer-search" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">Nombre o RNC</label>
        <input id="customer-search" type="search" name="search" value="{{ request('search') }}" placeholder="Buscar por nombre o RNC" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
    </div>
</x-filter-bar>

<section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm" data-responsive-table>
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Cliente</th>
                    <th class="px-5 py-3">RNC</th>
                    <th class="px-5 py-3">Crédito</th>
                    <th class="px-5 py-3">Estado</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($customers as $customer)
                    <tr>
                        <td class="px-5 py-4">
                            <a class="font-bold text-slate-900 hover:text-blue-700" href="{{ route('customers.show', $customer) }}">{{ $customer->legal_name }}</a>
                            @if($customer->trade_name)<span class="block text-xs text-slate-500">{{ $customer->trade_name }}</span>@endif
                        </td>
                        <td class="px-5 py-4 font-mono text-xs">{{ $customer->tax_id ?: 'Sin RNC' }}</td>
                        <td class="px-5 py-4">RD$ {{ number_format((float) ($customer->creditTerms->credit_limit ?? 0), 2) }}</td>
                        <td class="px-5 py-4">
                            @if($customer->blocked)
                                <span class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-bold text-red-700">Bloqueado</span>
                            @elseif($customer->active)
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Activo</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">Inactivo</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-10 text-slate-500" colspan="4">No hay clientes con ese criterio.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 p-4">{{ $customers->links() }}</div>
</section>
@endsection
