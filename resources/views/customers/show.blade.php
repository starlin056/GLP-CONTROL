@extends('layouts.app')
@section('title', $customer->legal_name)
@section('heading', 'Cliente')
@section('content')
<a class="inline-flex items-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-blue-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ route('customers.index') }}">Volver a clientes</a>
@if(session('status'))<div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif

<section class="mt-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Ficha comercial</p>
            <h1 class="mt-1 text-3xl font-black text-slate-900">{{ $customer->legal_name }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $customer->trade_name ?: 'Sin nombre comercial' }} · RNC {{ $customer->tax_id ?: 'Sin RNC' }}</p>
        </div>
        <div class="rounded-2xl bg-slate-50 px-4 py-3 text-right">
            <p class="text-[11px] font-bold uppercase text-slate-400">Crédito disponible</p>
            <p class="text-xl font-black text-slate-900">RD$ {{ number_format((float) $statement['available_credit'], 2) }}</p>
        </div>
    </div>
    @if($customer->taxProfile)
        <dl class="mt-5 grid gap-3 text-sm md:grid-cols-3">
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-400">Estado DGII</dt><dd class="mt-1 font-bold">{{ $customer->taxProfile->tax_status ?: 'Sin consulta' }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-400">Actividad</dt><dd class="mt-1 font-semibold">{{ $customer->taxProfile->economic_activity ?: 'No informada' }}</dd></div>
            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-400">Régimen</dt><dd class="mt-1 font-semibold">{{ $customer->taxProfile->payment_regime ?: 'No informado' }}</dd></div>
        </dl>
    @endif

    @can('customers.update')
    <form method="post" action="{{ route('customers.update', $customer) }}" data-rnc-lookup data-rnc-url="{{ route('customers.rnc-lookup') }}" class="mt-6 grid gap-4 border-t border-slate-100 pt-5 md:grid-cols-2">
        @csrf @method('PUT')
        <input type="hidden" name="type" value="{{ $customer->type }}">
        <input type="hidden" name="active" value="0">
        <label class="text-sm font-semibold text-slate-700">RNC o cédula
            <input name="tax_id" data-rnc-input value="{{ $customer->tax_id }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
            <span data-rnc-status class="mt-1 block text-xs font-semibold text-slate-500">Una consulta vigente y activa es obligatoria si hay RNC.</span>
        </label>
        <label class="text-sm font-semibold text-slate-700">Razón social
            <input name="legal_name" data-rnc-legal value="{{ $customer->legal_name }}" required class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Nombre comercial
            <input name="trade_name" data-rnc-trade value="{{ $customer->trade_name }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Correo
            <input type="email" name="email" value="{{ $customer->email }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Teléfono
            <input name="phone" value="{{ $customer->phone }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
        </label>
        <label class="text-sm font-semibold text-slate-700">Dirección
            <input name="address" value="{{ $customer->address }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
        </label>
        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="active" value="1" @checked($customer->active)> Activo</label>
        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="blocked" value="1" @checked($customer->blocked)> Bloqueado para crédito</label>
        @can('customers.manage_credit')
            <label class="text-sm font-semibold text-slate-700">Límite RD$
                <input type="number" step="0.01" min="0" name="credit_limit" value="{{ $customer->creditTerms->credit_limit ?? '0.00' }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
            </label>
            <label class="text-sm font-semibold text-slate-700">Días
                <input type="number" min="0" name="credit_days" value="{{ $customer->creditTerms->credit_days ?? 0 }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
            </label>
        @endcan
        <div class="md:col-span-2"><button class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white">Actualizar ficha</button></div>
    </form>
    @endcan
</section>

<section class="mt-6 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 p-6">
        <h2 class="text-lg font-black">Estado de cuenta</h2>
        <p class="mt-1 text-sm text-slate-500">Saldo abierto RD$ {{ number_format((float) $statement['open_balance'], 2) }}</p>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Factura a crédito</th><th class="px-5 py-3">Emisión</th><th class="px-5 py-3">Vence</th><th class="px-5 py-3">Saldo</th><th class="px-5 py-3">Cobros</th><th class="px-5 py-3">Estado</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($statement['rows'] as $row)
                    <tr>
                        <td class="px-5 py-3 font-semibold">
                            <a class="text-blue-700" href="{{ route('receivables.show', $row['receivable']) }}">{{ $row['invoice'] ?: 'Sin comprobante' }}</a>
                            @if($row['sale_number'])<span class="block text-xs text-slate-500">{{ $row['sale_number'] }}</span>@endif
                        </td>
                        <td class="px-5 py-3">{{ $row['issued_at']?->format('d/m/Y') }}</td>
                        <td class="px-5 py-3">{{ $row['due_at']?->format('d/m/Y') }}</td>
                        <td class="px-5 py-3 font-bold">RD$ {{ number_format((float) $row['balance'], 2) }}</td>
                        <td class="px-5 py-3">{{ $row['receipts'] ?: '—' }}</td>
                        <td class="px-5 py-3">{{ ['open' => 'Pendiente', 'partial' => 'Abono parcial', 'paid' => 'Cobrada', 'overdue' => 'Vencida'][$row['status']] ?? $row['status'] }}</td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-8 text-slate-500" colspan="6">Sin cuentas por cobrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
