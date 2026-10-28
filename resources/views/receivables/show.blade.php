@extends('layouts.app')
@section('title', 'Cuenta por cobrar')
@section('heading', 'Cuenta por cobrar')
@section('content')
<a class="text-sm font-bold text-blue-700" href="{{ route('receivables.index') }}">Volver a la cartera</a>
@if(session('status'))<div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif
<section class="mt-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
    @php
        $invoice = $receivable->invoice;
        $statusLabels = ['open' => 'Pendiente', 'partial' => 'Abono parcial', 'paid' => 'Cobrada', 'overdue' => 'Vencida'];
    @endphp
    <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Factura a crédito</p>
    <h1 class="mt-1 text-2xl font-black">{{ $receivable->customer->legal_name }}</h1>
    <p class="mt-1 text-sm text-slate-500">
        {{ $invoice->ncf ?? 'Sin comprobante' }}
        @if($invoice?->sale)
            · <a class="font-bold text-blue-700" href="{{ route('sales.show', $invoice->sale) }}">{{ $invoice->sale->sale_number }}</a>
        @endif
        · {{ $statusLabels[$receivable->status] ?? $receivable->status }}
    </p>
    <p class="mt-2 text-sm text-slate-500">Emitida por RD$ {{ number_format((float) $receivable->original_amount, 2) }} · vence {{ $receivable->due_at->format('d/m/Y') }}</p>
    <p class="mt-4 text-3xl font-black">RD$ {{ number_format((float) $balance, 2) }}</p>
    <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Saldo pendiente</p>

    @can('receivables.collect')
    @if($balance !== '0.00' && $balance[0] !== '-')
    <form method="post" action="{{ route('receivables.collect') }}" class="mt-6 grid gap-3 rounded-2xl bg-slate-50 p-4 md:grid-cols-3">
        @csrf
        <input type="hidden" name="customer_id" value="{{ $receivable->customer_id }}">
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="allocations[0][receivable_id]" value="{{ $receivable->id }}">
        <label class="text-sm font-semibold">Monto RD$<input name="amount" value="{{ $balance }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm"><input type="hidden" name="allocations[0][amount]" value="{{ $balance }}"></label>
        <label class="text-sm font-semibold">Método
            <select name="payment_method" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
                <option value="cash">Efectivo</option>
                <option value="transfer">Transferencia</option>
                <option value="card">Tarjeta</option>
            </select>
        </label>
        <label class="text-sm font-semibold">Referencia<input name="reference" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm"></label>
        <label class="flex items-center gap-2 text-sm font-semibold md:col-span-3"><input type="checkbox" name="allow_advance" value="1"> Permitir que el excedente quede como anticipo</label>
        <div class="md:col-span-3"><button class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white">Registrar cobro</button></div>
    </form>
    @endif
    @endcan

    <h2 class="mt-8 font-black">Cobros aplicados a esta factura</h2>
    <ul class="mt-3 space-y-2 text-sm">
        @php($postedAllocations = $receivable->allocations->filter(fn ($allocation) => $allocation->receipt))
        @forelse($postedAllocations as $allocation)
            <li class="flex flex-col gap-1 rounded-xl bg-slate-50 px-3 py-2 sm:flex-row sm:items-center sm:justify-between">
                <span>
                    <b>{{ $allocation->receipt->number }}</b>
                    · {{ $allocation->receipt->received_at?->format('d/m/Y H:i') }}
                    · {{ ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'bonogas' => 'BONOGAS', 'cheque' => 'Cheque'][$allocation->receipt->payment_method] ?? $allocation->receipt->payment_method }}
                    · {{ $invoice->ncf ?? 'Sin comprobante' }}
                    <span class="block text-xs text-slate-500">{{ $allocation->receipt->status === 'reversed' ? 'Reversado' : 'Aplicado' }}</span>
                </span>
                <strong>RD$ {{ number_format((float) $allocation->amount, 2) }}</strong>
            </li>
        @empty
            <li class="text-slate-500">Esta factura todavía no tiene cobros.</li>
        @endforelse
    </ul>

    <h2 class="mt-8 font-black">Movimientos</h2>
    <ul class="mt-3 space-y-2 text-sm">
        @forelse($receivable->movements as $movement)
            <li class="flex justify-between rounded-xl bg-slate-50 px-3 py-2"><span>{{ ['charge' => 'Cargo de la factura', 'payment' => 'Cobro', 'reversal' => 'Reversión del cobro'][$movement->type] ?? $movement->type }}</span><strong>RD$ {{ number_format((float) $movement->amount, 2) }}</strong></li>
        @empty
            <li class="text-slate-500">Sin movimientos.</li>
        @endforelse
    </ul>

    @can('receivables.reverse')
        <div class="mt-6 space-y-3">
        @foreach($receivable->allocations as $allocation)
            @if($allocation->receipt && $allocation->receipt->status === 'posted')
                <form method="post" action="{{ route('receivables.reverse', $allocation->receipt) }}" class="flex flex-col gap-2 rounded-2xl border border-red-100 p-3 sm:flex-row">
                    @csrf
                    <input name="reason" required minlength="8" placeholder="Motivo de la reversión" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <button class="rounded-xl border border-red-200 px-3 py-2 text-sm font-bold text-red-700">Reversar {{ $allocation->receipt->number }}</button>
                </form>
            @endif
        @endforeach
        </div>
    @endcan
</section>
@endsection
