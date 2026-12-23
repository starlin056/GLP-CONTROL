@extends('layouts.app')
@section('title', 'Cuentas por cobrar')
@section('heading', 'Cuentas por cobrar')
@section('content')
<x-page-header
    eyebrow="Comercial"
    title="Cuentas por cobrar"
    description="Cartera abierta, antigüedad y cobros del período."
>
    <x-slot:actions>
        @can('receivables.export')
            <a class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-center text-sm font-bold text-slate-700 hover:bg-slate-50" href="{{ route('receivables.export') }}">Exportar CSV</a>
        @endcan
    </x-slot:actions>
</x-page-header>
@if(session('status'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif

<form method="get" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4">
    <label class="text-xs font-bold uppercase text-slate-500">Desde<input type="date" name="from" value="{{ $from }}" class="mt-1 block rounded-xl border border-slate-300 px-3 py-2 text-sm"></label>
    <label class="text-xs font-bold uppercase text-slate-500">Hasta<input type="date" name="to" value="{{ $to }}" class="mt-1 block rounded-xl border border-slate-300 px-3 py-2 text-sm"></label>
    <button class="min-h-11 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Actualizar período</button>
</form>

<div class="mb-6 grid gap-3 md:grid-cols-4">
    @foreach(['0_30' => '0 a 30 días', '31_60' => '31 a 60 días', '61_90' => '61 a 90 días', '90_plus' => 'Más de 90 días'] as $key => $label)
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-bold uppercase text-slate-400">{{ $label }}</p>
            <p class="mt-2 text-xl font-black">RD$ {{ number_format((float) $portfolio['aging'][$key], 2) }}</p>
        </article>
    @endforeach
</div>
<section class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 text-sm md:grid-cols-3">
    <p>Cobrado en el período <strong>RD$ {{ number_format((float) $collections['collected'], 2) }}</strong></p>
    <p>Facturado <strong>RD$ {{ number_format((float) $collections['charged'], 2) }}</strong></p>
    <p>Recuperación <strong>{{ $collections['recovery_ratio'] }}%</strong></p>
</section>

<section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 p-5"><h2 class="font-black">Cartera abierta</h2></div>
    <div class="table-scroll table-scroll-sticky">
        <table class="min-w-[600px] w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Cliente</th><th class="px-5 py-3">Factura a crédito</th><th class="px-5 py-3">Vence</th><th class="px-5 py-3">Saldo</th><th class="px-5 py-3">Acción</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($portfolio['open'] as $row)
                    @php($invoice = $row['receivable']->invoice)
                    <tr>
                        <td class="px-5 py-3 font-semibold">{{ $row['receivable']->customer->legal_name }}</td>
                        <td class="px-5 py-3">
                            <span class="font-semibold">{{ $invoice->ncf ?? 'Sin comprobante' }}</span>
                            @if($invoice?->sale)
                                <a class="mt-0.5 block text-xs font-bold text-blue-700" href="{{ route('sales.show', $invoice->sale) }}">{{ $invoice->sale->sale_number }}</a>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-5 py-3">{{ $row['receivable']->due_at->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap px-5 py-3 font-bold">RD$ {{ number_format((float) $row['balance'], 2) }}</td>
                        <td class="whitespace-nowrap px-5 py-3 text-right"><a class="font-bold text-blue-700" href="{{ route('receivables.show', $row['receivable']) }}">Cobrar</a></td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-8 text-slate-500" colspan="5">No hay saldos abiertos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="mt-6 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 p-5">
        <h2 class="font-black">Cobros del período</h2>
        <p class="mt-1 text-sm text-slate-500">Cada cobro queda ligado a la factura que se emitió a crédito.</p>
    </div>
    <div class="table-scroll table-scroll-sticky">
        <table class="min-w-[640px] w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Recibo</th><th class="px-5 py-3">Cliente</th><th class="px-5 py-3">Factura a crédito</th><th class="px-5 py-3">Método</th><th class="px-5 py-3">Monto</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($collections['receipts'] as $receipt)
                    <tr>
                        <td class="px-5 py-3">
                            <span class="font-semibold">{{ $receipt->number }}</span>
                            <span class="block text-xs text-slate-500">{{ $receipt->received_at?->format('d/m/Y H:i') }}</span>
                        </td>
                        <td class="px-5 py-3">{{ $receipt->customer->legal_name ?? 'Cliente' }}</td>
                        <td class="px-5 py-3">
                            @forelse($receipt->allocations as $allocation)
                                @php($invoice = $allocation->receivable?->invoice)
                                <div class="py-0.5">
                                    <span class="font-semibold">{{ $invoice->ncf ?? 'Sin comprobante' }}</span>
                                    @if($invoice?->sale)
                                        <a class="ml-1 text-xs font-bold text-blue-700" href="{{ route('sales.show', $invoice->sale) }}">{{ $invoice->sale->sale_number }}</a>
                                    @endif
                                    <span class="block text-xs text-slate-500">RD$ {{ number_format((float) $allocation->amount, 2) }}</span>
                                </div>
                            @empty
                                <span class="text-slate-500">Sin factura asignada</span>
                            @endforelse
                        </td>
                        <td class="px-5 py-3">{{ ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'bonogas' => 'BONOGAS', 'cheque' => 'Cheque'][$receipt->payment_method] ?? $receipt->payment_method }}</td>
                        <td class="px-5 py-3 font-bold">RD$ {{ number_format((float) $receipt->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-8 text-slate-500" colspan="5">No hay cobros en el período seleccionado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="mt-6 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="font-black">Mayor deuda</h2>
    <ul class="mt-3 space-y-2 text-sm">
        @forelse($portfolio['top'] as $row)
            <li class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2"><span>{{ $row['customer'] }}</span><strong>RD$ {{ number_format((float) $row['balance'], 2) }}</strong></li>
        @empty
            <li class="text-slate-500">Sin concentración de deuda.</li>
        @endforelse
    </ul>
</section>
@endsection
