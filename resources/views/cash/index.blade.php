@extends('layouts.app')
@section('title', 'Turnos y caja · GLP Control')
@section('heading', 'Turnos y caja')
@section('content')
@php
    $creditCollections = $activeShift?->cashMovements->where('type', 'customer_receipt')->groupBy('payment_method')->map(fn ($rows) => round((float) $rows->sum(fn ($row) => $row->direction === 'in' ? (float) $row->amount : -((float) $row->amount)), 2)) ?? collect();
    $cashSales = (float) ($paymentTotals['cash'] ?? 0);
    $creditCash = (float) ($creditCollections['cash'] ?? 0);
    $manualIncome = (float) ($activeShift?->cashMovements->where('payment_method', 'cash')->where('type', 'income')->where('direction', 'in')->sum('amount') ?? 0);
    $manualExpenses = (float) ($activeShift?->cashMovements->where('payment_method', 'cash')->where('type', 'expense')->where('direction', 'out')->sum('amount') ?? 0);
    $currentExpected = $activeShift ? (float) $activeShift->opening_cash + $cashSales + $creditCash + $manualIncome - $manualExpenses : 0;
    $activeExpectedPayments = collect([
        'cash' => $currentExpected,
        'card' => (float) ($paymentTotals['card'] ?? 0) + (float) ($creditCollections['card'] ?? 0),
        'bonogas' => (float) ($paymentTotals['bonogas'] ?? 0) + (float) ($creditCollections['bonogas'] ?? 0),
        'transfer' => (float) ($paymentTotals['transfer'] ?? 0) + (float) ($creditCollections['transfer'] ?? 0),
        'cheque' => (float) ($paymentTotals['cheque'] ?? 0) + (float) ($creditCollections['cheque'] ?? 0),
    ]);
@endphp

<x-page-header
    eyebrow="Control diario"
    title="Turnos, flujo de caja y cuadre"
    description="El cajero abre y entrega el turno; la administración revisa y aprueba el cierre definitivo."
>
    <x-slot:meta>
        <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-extrabold {{ !$activeShift ? 'border-slate-200 bg-white text-slate-700' : ($activeShift->status === 'open' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900') }}">
            {{ !$activeShift ? 'Sin turno abierto' : ($activeShift->status === 'open' ? 'Turno abierto: '.$activeShift->shift_number : 'Pendiente aprobación: '.$activeShift->shift_number) }}
        </span>
        <span class="inline-flex items-center rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">
            Hoy: {{ $today['count'] }} ventas · RD$ {{ number_format($today['total'], 2) }} · {{ number_format($today['gallons'], 2) }} gal
        </span>
        @if($activeShift)
            <span class="inline-flex items-center rounded-full bg-slate-900 px-3 py-1 text-xs font-bold text-white">
                Efectivo esperado: RD$ {{ number_format($activeShift->expected_cash ?? $currentExpected, 2) }}
            </span>
        @endif
    </x-slot:meta>
    <x-slot:actions>
        @can('sales.view')
            <a href="{{ route('sales.index') }}" class="inline-flex min-h-11 items-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-xs transition hover:bg-blue-700">Ir al punto de venta →</a>
        @endcan
    </x-slot:actions>
</x-page-header>

@if(session('status'))<div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">✓ {{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"><p class="font-bold">Revise la información:</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if(!$activeShift)
<section class="rounded-3xl border border-blue-200 bg-gradient-to-br from-white via-blue-50/60 to-slate-50 shadow-sm">
    <div class="border-b border-blue-100 bg-white/80 p-5 sm:p-6">
        <h2 class="text-xl font-black text-slate-900">Abrir turno de caja</h2>
        <p class="mt-1 text-sm text-slate-500">Cuente el fondo inicial y copie el totalizador visible de cada manguera antes de la primera venta.</p>
    </div>
    @can('cash.open')
    <form method="post" action="{{ route('cash.open') }}" class="grid gap-6 p-5 sm:p-6 lg:grid-cols-[340px_1fr]">
        @csrf
        <div class="space-y-4 rounded-2xl border border-blue-200 bg-white p-5">
            <label>Fondo inicial en efectivo (RD$)
                <input name="opening_cash" type="number" inputmode="decimal" min="0" step="0.01" value="{{ old('opening_cash', 0) }}" placeholder="Ej. 5000.00" required>
            </label>
            <label>Observación de apertura
                <textarea name="opening_notes" rows="3" placeholder="Ej. Fondo contado y entregado por administración">{{ old('opening_notes') }}</textarea>
            </label>
        </div>
        <div>
            <h3 class="font-black text-slate-900">Lecturas de apertura por manguera</h3>
            <p class="mt-1 text-sm text-slate-500">Copie exactamente cada contador acumulado visible en el dispensador.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach($dispensers as $dispenser)
                    <label class="rounded-2xl border border-slate-200 bg-white p-4">
                        <span class="flex items-center justify-between gap-2">
                            <b class="text-slate-900">{{ $dispenser->code }}</b>
                            <small class="text-slate-500">Último: {{ number_format((float) $dispenser->current_totalizer_gallons, 4) }}</small>
                        </span>
                        <input name="readings[{{ $dispenser->id }}]" type="number" inputmode="decimal" min="{{ $dispenser->current_totalizer_gallons }}" step="0.0001" value="{{ old('readings.'.$dispenser->id, $dispenser->current_totalizer_gallons) }}" placeholder="Ej. 15200.0000" required>
                    </label>
                @endforeach
            </div>
            <button type="submit" class="mt-5 w-full min-h-12 rounded-xl bg-blue-600 px-4 py-4 font-black text-white shadow-sm transition hover:bg-blue-700">Confirmar apertura del turno</button>
        </div>
    </form>
    @endcan
</section>
@elseif($activeShift->status === 'open')
<div class="grid gap-6 xl:grid-cols-[1fr_380px]">
    <div class="space-y-6">
        <section class="rounded-3xl border border-amber-200 bg-white shadow-sm">
            <div class="border-b border-amber-200 bg-amber-50 p-5 sm:p-6">
                <h2 class="text-xl font-black text-amber-950">Entregar turno y cuadrar todos los cobros</h2>
                <p class="mt-1 text-sm text-amber-800">Verifique medidores por manguera y cada método utilizado. Después del envío no se permitirán ventas hasta la aprobación.</p>
            </div>
            <form method="post" action="{{ route('cash.submit-close', $activeShift) }}" class="p-5 sm:p-6" data-cash-close-form>
                @csrf
                <div>
                    <h3 class="font-black text-slate-900">1. Lecturas de cierre por manguera</h3>
                    <p class="mt-1 text-sm text-slate-500">Agrupado por manguera: apertura, lectura final, galones medidos y diferencia frente a ventas.</p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach($activeShift->readings as $reading)
                            @php
                                $openingVal = (float) $reading->opening_totalizer;
                                $soldVal = (float) ($reading->live_registered_gallons ?? 0);
                                $expectedClosing = $openingVal + $soldVal;
                                $currentInput = old('readings.'.$reading->dispenser_id, number_format($expectedClosing, 4, '.', ''));
                            @endphp
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4" data-hose-reconcile data-opening="{{ $openingVal }}" data-sold="{{ $soldVal }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-base font-black text-slate-900">{{ $reading->dispenser->code }}</span>
                                    <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold text-slate-600 border border-slate-200">Inicial: {{ number_format($openingVal, 4) }}</span>
                                </div>
                                <label class="mt-2 block text-xs font-bold text-slate-600">
                                    Lectura final del totalizador
                                    <input
                                        name="readings[{{ $reading->dispenser_id }}]"
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        step="0.0001"
                                        value="{{ $currentInput }}"
                                        placeholder="Ej. 15310.2500"
                                        data-hose-final-input
                                        required
                                    >
                                </label>
                                <dl class="mt-3 grid grid-cols-3 gap-2 rounded-xl border border-slate-200/80 bg-white px-3 py-2 text-[11px]">
                                    <div><dt class="text-slate-500">Medidor</dt><dd class="font-bold text-slate-900" data-hose-meter>{{ number_format(max(0, (float) $currentInput - $openingVal), 4) }}</dd></div>
                                    <div><dt class="text-slate-500">Ventas</dt><dd class="font-bold text-slate-900">{{ number_format($soldVal, 4) }}</dd></div>
                                    <div class="text-right"><dt class="text-slate-500">Diferencia</dt><dd class="font-black text-emerald-700" data-hose-diff>0.0000</dd></div>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="mt-8 border-t border-slate-200 pt-6">
                    <h3 class="font-black text-slate-900">2. Cuadre por método de pago</h3>
                    <p class="mt-1 text-sm text-slate-500">Montos calculados por el sistema a partir de ventas y movimientos. Esperado, contado y diferencia permanecen juntos por cada método.</p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach($paymentLabels as $method => $label)
                            @php
                                $expectedMethod = (float) $activeExpectedPayments[$method];
                                $countedVal = old('counted_payments.'.$method, number_format($expectedMethod, 2, '.', ''));
                            @endphp
                            @if($method === 'cash' || $expectedMethod > 0)
                                <div class="rounded-2xl border {{ in_array($method, ['card', 'bonogas'], true) ? 'border-blue-200 bg-blue-50/60' : 'border-slate-200 bg-white' }} p-4" data-method-reconcile data-expected="{{ $expectedMethod }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="font-black text-slate-900">{{ $label }}</p>
                                            <p class="text-[11px] text-slate-500">
                                                @if($method === 'cash') Incluye fondo y movimientos de efectivo
                                                @elseif($method === 'card') Total de pagos con tarjeta
                                                @elseif($method === 'bonogas') Total de pagos con BONOGAS
                                                @else Cobros verificados por documento @endif
                                            </p>
                                        </div>
                                        <div class="text-right">
                                            <span class="block text-[10px] font-bold uppercase text-slate-500">Esperado</span>
                                            <b class="text-sm font-black text-slate-900">RD$ {{ number_format($expectedMethod, 2) }}</b>
                                        </div>
                                    </div>
                                    <label class="mt-3 block text-xs font-bold text-slate-600">
                                        Contado / verificado (RD$)
                                        <input
                                            name="counted_payments[{{ $method }}]"
                                            type="number"
                                            inputmode="decimal"
                                            min="0"
                                            step="0.01"
                                            value="{{ $countedVal }}"
                                            data-method-counted-input
                                            required
                                        >
                                    </label>
                                    <div class="mt-2.5 flex items-center justify-between rounded-xl bg-slate-50 px-3 py-1.5 text-xs">
                                        <span class="font-semibold text-slate-600">Diferencia</span>
                                        <span class="font-black text-emerald-700" data-method-diff>RD$ 0.00</span>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    <div class="mt-4 grid gap-3 rounded-2xl border border-slate-300 bg-slate-950 p-4 text-white sm:grid-cols-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase text-slate-400">Total esperado</p>
                            <p class="mt-0.5 text-lg font-black">RD$ {{ number_format((float) $activeExpectedPayments->sum(), 2) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] font-bold uppercase text-slate-400">Total contado</p>
                            <p class="mt-0.5 text-lg font-black" data-reconcile-counted-total>RD$ {{ number_format((float) $activeExpectedPayments->sum(), 2) }}</p>
                        </div>
                        <div class="sm:text-right">
                            <p class="text-[11px] font-bold uppercase text-slate-400">Diferencia total</p>
                            <p class="mt-0.5 text-lg font-black text-emerald-400" data-reconcile-diff-total>RD$ 0.00</p>
                        </div>
                    </div>
                </div>

                <details class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4"><summary class="cursor-pointer text-sm font-bold">Agregar observación interna (opcional)</summary><label class="mt-4 block">Observación del cierre<textarea name="closing_notes" rows="2" placeholder="Solo si existe alguna novedad">{{ old('closing_notes') }}</textarea></label></details>
                @if(auth()->user()->is_master || in_array(auth()->user()->roleSlug(), ['owner', 'admin'], true))
                    <label class="mt-4 flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                        <input type="checkbox" name="meter_reset" value="1" class="mt-1" @checked(old('meter_reset'))>
                        <span><b>Autorizar reinicio de medidor</b><small class="mt-1 block">Solo propietario o administrador. Permite registrar 0 cuando el totalizador fue reiniciado y deja la diferencia auditada contra las ventas.</small></span>
                    </label>
                @endif
                <button data-cash-close-submit disabled class="mt-5 w-full min-h-12 cursor-not-allowed rounded-xl bg-slate-300 px-4 py-4 font-black text-slate-600 transition">Complete el cuadre para continuar</button>
            </form>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 class="font-black text-slate-900">Movimiento de efectivo</h2>
            <p class="mt-1 text-sm text-slate-500">Registre entradas o salidas extraordinarias con su motivo.</p>
            <form method="post" action="{{ route('cash.movements.store', $activeShift) }}" class="mt-4 space-y-4">
                @csrf
                <label>Tipo
                    <select name="type" required>
                        <option value="expense">Salida / gasto</option>
                        <option value="income">Entrada adicional</option>
                    </select>
                </label>
                <label>Monto (RD$)
                    <input name="amount" type="number" inputmode="decimal" min="0.01" step="0.01" placeholder="Ej. 750.00" required>
                </label>
                <label>Motivo
                    <input name="description" placeholder="Ej. Compra urgente de material" minlength="5" maxlength="255" required>
                </label>
                <button type="submit" class="w-full min-h-11 rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white hover:bg-slate-800">Registrar movimiento</button>
            </form>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-emerald-700">Turno abierto</p>
                <h2 class="mt-1 text-xl font-black">{{ $activeShift->shift_number }}</h2>
                <p class="text-xs text-slate-500">{{ $activeShift->opener->name }} · {{ $activeShift->opened_at->format('d/m/Y H:i') }}</p>
            </div>
            <h3 class="mt-5 border-t border-slate-100 pt-4 font-black">Flujo del turno</h3>
            <dl class="mt-3 space-y-2.5 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Fondo inicial</dt><dd class="font-bold">RD$ {{ number_format((float) $activeShift->opening_cash, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Ventas en efectivo</dt><dd class="font-bold text-emerald-700">+ RD$ {{ number_format($cashSales, 2) }}</dd></div>
                @if($creditCash > 0)<div class="flex justify-between"><dt class="text-slate-500">Cobros de facturas a crédito</dt><dd class="font-bold text-emerald-700">+ RD$ {{ number_format($creditCash, 2) }}</dd></div>@endif
                @if($manualIncome > 0)<div class="flex justify-between"><dt class="text-slate-500">Entradas adicionales</dt><dd class="font-bold text-emerald-700">+ RD$ {{ number_format($manualIncome, 2) }}</dd></div>@endif
                @if($manualExpenses > 0)<div class="flex justify-between"><dt class="text-slate-500">Salidas en efectivo</dt><dd class="font-bold text-red-700">− RD$ {{ number_format($manualExpenses, 2) }}</dd></div>@endif
                @if($activeExpectedPayments['card'] > 0)<div class="flex justify-between border-t border-slate-100 pt-2.5"><dt class="text-slate-500">Tarjeta</dt><dd class="font-bold">RD$ {{ number_format($activeExpectedPayments['card'], 2) }}</dd></div>@endif
                @if($activeExpectedPayments['bonogas'] > 0)<div class="flex justify-between"><dt class="text-slate-500">BONOGAS</dt><dd class="font-bold">RD$ {{ number_format($activeExpectedPayments['bonogas'], 2) }}</dd></div>@endif
                @if($activeExpectedPayments['transfer'] > 0)<div class="flex justify-between"><dt class="text-slate-500">Transferencias</dt><dd class="font-bold">RD$ {{ number_format($activeExpectedPayments['transfer'], 2) }}</dd></div>@endif
                @if($activeExpectedPayments['cheque'] > 0)<div class="flex justify-between"><dt class="text-slate-500">Cheques</dt><dd class="font-bold">RD$ {{ number_format($activeExpectedPayments['cheque'], 2) }}</dd></div>@endif
                @if($activeShift->cashMovements->where('type', 'customer_receipt')->isNotEmpty())
                    <div class="border-t border-slate-100 pt-2.5 text-xs text-slate-600">
                        @foreach($activeShift->cashMovements->where('type', 'customer_receipt') as $movement)
                            <p class="mt-1">{{ $movement->description }}</p>
                        @endforeach
                    </div>
                @endif
                <div class="flex justify-between border-t border-slate-200 pt-3"><dt class="font-bold">Efectivo esperado</dt><dd class="text-lg font-black">RD$ {{ number_format($currentExpected, 2) }}</dd></div>
            </dl>
        </section>
    </aside>
</div>
@else
<section class="overflow-hidden rounded-3xl border border-amber-200 bg-white shadow-sm">
    <div class="flex flex-col justify-between gap-3 border-b border-amber-200 bg-amber-50 p-5 sm:flex-row sm:p-6">
        <div>
            <p class="text-xs font-bold uppercase text-amber-700">Cuadre pendiente de aprobación</p>
            <h2 class="mt-1 text-2xl font-black text-amber-950">{{ $activeShift->shift_number }}</h2>
            <p class="text-sm text-amber-800">Entregado por {{ $activeShift->submitter?->name }} el {{ $activeShift->submitted_at?->format('d/m/Y H:i') }}</p>
        </div>
        <div class="sm:text-right">
            <p class="text-xs font-bold uppercase text-amber-700">Diferencia total del cuadre</p>
            <p class="text-3xl font-black {{ abs((float) ($activeShift->reconciliation_difference ?? $activeShift->cash_difference)) > .01 ? 'text-red-700' : 'text-emerald-700' }}">
                RD$ {{ number_format((float) ($activeShift->reconciliation_difference ?? $activeShift->cash_difference), 2) }}
            </p>
        </div>
    </div>
    <div class="grid gap-6 p-5 sm:p-6 lg:grid-cols-[1fr_360px]">
        <div class="min-w-0">
            <h3 class="font-black">Conciliación de mangueras</h3>
            <p class="mt-0.5 text-xs text-slate-500">Deslice horizontalmente para comparar columnas; la manguera permanece fija.</p>
            <div class="table-scroll table-scroll-sticky mt-3 rounded-2xl border border-slate-200">
                <table class="min-w-[520px] w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">Manguera</th>
                            <th class="px-4 py-3 text-right text-xs font-bold uppercase text-slate-500">Inicial</th>
                            <th class="px-4 py-3 text-right text-xs font-bold uppercase text-slate-500">Final</th>
                            <th class="px-4 py-3 text-right text-xs font-bold uppercase text-slate-500">Medidor</th>
                            <th class="px-4 py-3 text-right text-xs font-bold uppercase text-slate-500">Ventas</th>
                            <th class="px-4 py-3 text-right text-xs font-bold uppercase text-slate-500">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($activeShift->readings as $reading)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 font-bold text-slate-900">{{ $reading->dispenser->code }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600">{{ number_format((float) $reading->opening_totalizer, 4) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600">{{ $reading->closing_totalizer !== null ? number_format((float) $reading->closing_totalizer, 4) : '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">{{ number_format((float) $reading->meter_gallons, 4) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">{{ number_format((float) $reading->registered_gallons, 4) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-bold {{ abs((float) $reading->difference_gallons) > .01 ? 'text-red-700' : 'text-emerald-700' }}">{{ number_format((float) $reading->difference_gallons, 4) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @php
            $storedExpected = $activeShift->expected_payment_totals ?? [];
            $storedCounted = $activeShift->counted_payment_totals ?? [];
            $storedDifferences = $activeShift->payment_differences ?? [];
            $isLegacyVerifone = array_key_exists('verifone', $storedExpected)
                && ! array_key_exists('card', $storedExpected)
                && ! array_key_exists('bonogas', $storedExpected);
            $pendingPaymentLabels = $isLegacyVerifone
                ? ['cash' => 'EFECTIVO', 'verifone' => 'VERIFONE (TARJETA + BONOGAS)', 'transfer' => 'TRANSFERENCIA', 'cheque' => 'CHEQUE']
                : $paymentLabels;
            $pendingExpected = ['cash' => (float) ($storedExpected['cash'] ?? $activeShift->expected_cash)];
            $pendingCounted = ['cash' => (float) ($storedCounted['cash'] ?? $activeShift->counted_cash)];
            $pendingDifferences = ['cash' => (float) ($storedDifferences['cash'] ?? $activeShift->cash_difference)];
            foreach (array_keys($pendingPaymentLabels) as $method) {
                if ($method === 'cash') continue;
                $pendingExpected[$method] = (float) ($storedExpected[$method] ?? 0);
                $pendingCounted[$method] = (float) ($storedCounted[$method] ?? 0);
                $pendingDifferences[$method] = (float) ($storedDifferences[$method] ?? 0);
            }
            $isOwnShift = (int) $activeShift->opened_by === (int) auth()->id() || (int) $activeShift->submitted_by === (int) auth()->id();
            $canSelfApprove = auth()->user()->is_master || in_array(auth()->user()->roleSlug(), ['owner', 'admin'], true);
            $hasReconciliationDifference = abs((float) ($activeShift->reconciliation_difference ?? $activeShift->cash_difference)) > .01
                || $activeShift->readings->contains(fn ($reading) => abs((float) $reading->difference_gallons) > .01);
        @endphp
        <aside class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
            <h3 class="font-black">Cuadre por método</h3>
            <div class="mt-4 divide-y divide-slate-100">
                @foreach($pendingPaymentLabels as $method => $label)
                    @php($expected = $pendingExpected[$method])
                    @if($method === 'cash' || $expected > 0)
                        <div class="py-3">
                            <div class="flex justify-between gap-3"><span class="text-sm font-semibold text-slate-700">{{ $label }}</span><b>RD$ {{ number_format($pendingCounted[$method], 2) }}</b></div>
                            <p class="mt-1 text-right text-xs {{ abs($pendingDifferences[$method]) > .01 ? 'text-red-700 font-bold' : 'text-emerald-700' }}">Esperado RD$ {{ number_format($expected, 2) }} · Diferencia RD$ {{ number_format($pendingDifferences[$method], 2) }}</p>
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="mt-4 border-t border-slate-200 pt-4">
                <div class="flex justify-between"><span>Total verificado</span><b>RD$ {{ number_format((float) ($activeShift->counted_reconciliation_total ?? $activeShift->counted_cash), 2) }}</b></div>
                <div class="mt-2 flex justify-between text-lg"><span class="font-black">Diferencia total</span><b>RD$ {{ number_format((float) ($activeShift->reconciliation_difference ?? $activeShift->cash_difference), 2) }}</b></div>
            </div>
            @can('cash.approve')
                @if($isOwnShift && $canSelfApprove && !$hasReconciliationDifference)
                    <form method="post" action="{{ route('cash.approve', $activeShift) }}" class="mt-6 space-y-3">@csrf<label>Confirme su contraseña administrativa<input name="admin_password" type="password" autocomplete="current-password" required></label><button class="w-full min-h-12 rounded-xl bg-emerald-600 px-4 py-4 font-black text-white">Confirmar y cerrar mi turno</button><p class="text-xs text-slate-500">La autoaprobación quedará registrada en auditoría.</p></form>
                @elseif($isOwnShift)
                    <p class="mt-6 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">{{ $hasReconciliationDifference ? 'Este turno tiene diferencias y requiere otro administrador.' : 'Esperando revisión de otro usuario autorizado.' }}</p>
                @else
                    <form method="post" action="{{ route('cash.approve', $activeShift) }}" class="mt-6">@csrf<button class="w-full min-h-12 rounded-xl bg-emerald-600 px-4 py-4 font-black text-white">Aprobar cierre definitivo</button></form>
                @endif
            @else
                <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-500">Esperando revisión de un usuario autorizado.</p>
            @endcan
        </aside>
    </div>
</section>
@endif

<section class="mt-7 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 p-5 sm:p-6">
        <h2 class="text-lg font-black">Historial de turnos y cierres</h2>
        <p class="text-sm text-slate-500">Abra el detalle para revisar, imprimir y firmar el cuadre completo.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full" data-responsive-table>
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Turno</th>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Responsable</th>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Apertura</th>
                    <th class="px-5 py-3 text-right text-xs font-bold uppercase text-slate-500">Total conciliado</th>
                    <th class="px-5 py-3 text-right text-xs font-bold uppercase text-slate-500">Diferencia total</th>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Estado</th>
                    <th class="px-5 py-3 text-right text-xs font-bold uppercase text-slate-500">Acción</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($recentShifts as $shift)
                    <tr>
                        <td class="px-5 py-4 font-bold">{{ $shift->shift_number }}</td>
                        <td class="px-5 py-4 text-sm">{{ $shift->opener->name }}</td>
                        <td class="px-5 py-4 text-sm">{{ $shift->opened_at->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-4 text-right text-sm">{{ ($shift->counted_reconciliation_total ?? $shift->counted_cash) !== null ? 'RD$ '.number_format((float) ($shift->counted_reconciliation_total ?? $shift->counted_cash), 2) : 'Pendiente' }}</td>
                        <td class="px-5 py-4 text-right text-sm font-bold">{{ ($shift->reconciliation_difference ?? $shift->cash_difference) !== null ? 'RD$ '.number_format((float) ($shift->reconciliation_difference ?? $shift->cash_difference), 2) : '—' }}</td>
                        <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $shift->status === 'closed' ? 'bg-emerald-50 text-emerald-700' : ($shift->status === 'open' ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-700') }}">{{ ['open' => 'Abierto', 'pending_approval' => 'Pendiente', 'closed' => 'Cerrado'][$shift->status] ?? $shift->status }}</span></td>
                        <td class="px-5 py-4 text-right"><a href="{{ route('cash.show', $shift) }}" class="inline-flex rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-black text-blue-700 hover:bg-blue-100">Ver / imprimir</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">No hay turnos registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if($activeShift && $activeShift->status === 'open')
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const updateHoses = () => {
        document.querySelectorAll('[data-hose-reconcile]').forEach((card) => {
            const opening = Number(card.dataset.opening || 0);
            const sold = Number(card.dataset.sold || 0);
            const input = card.querySelector('[data-hose-final-input]');
            const meterEl = card.querySelector('[data-hose-meter]');
            const diffEl = card.querySelector('[data-hose-diff]');
            const finalVal = Number(input?.value || 0);
            const meter = Math.max(0, finalVal - opening);
            const diff = meter - sold;
            if (meterEl) meterEl.textContent = meter.toFixed(4);
            if (diffEl) {
                diffEl.textContent = `${diff > 0 ? '+' : ''}${diff.toFixed(4)}`;
                diffEl.className = Math.abs(diff) > 0.01 ? 'font-black text-red-700' : 'font-black text-emerald-700';
            }
        });
    };

    const updatePayments = () => {
        let totalExpected = 0;
        let totalCounted = 0;
        document.querySelectorAll('[data-method-reconcile]').forEach((card) => {
            const expected = Number(card.dataset.expected || 0);
            const input = card.querySelector('[data-method-counted-input]');
            const diffEl = card.querySelector('[data-method-diff]');
            const counted = Number(input?.value || 0);
            const diff = counted - expected;
            totalExpected += expected;
            totalCounted += counted;
            if (diffEl) {
                diffEl.textContent = `${diff > 0 ? '+' : ''}RD$ ${diff.toFixed(2)}`;
                diffEl.className = Math.abs(diff) > 0.01 ? 'font-black text-red-700' : 'font-black text-emerald-700';
            }
        });
        const totalDiff = totalCounted - totalExpected;
        const countedTotalEl = document.querySelector('[data-reconcile-counted-total]');
        const diffTotalEl = document.querySelector('[data-reconcile-diff-total]');
        if (countedTotalEl) countedTotalEl.textContent = `RD$ ${totalCounted.toFixed(2)}`;
        if (diffTotalEl) {
            diffTotalEl.textContent = `${totalDiff > 0 ? '+' : ''}RD$ ${totalDiff.toFixed(2)}`;
            diffTotalEl.className = `mt-0.5 text-lg font-black ${Math.abs(totalDiff) > 0.01 ? 'text-red-400' : 'text-emerald-400'}`;
        }
    };

    document.querySelectorAll('[data-hose-final-input]').forEach((el) => el.addEventListener('input', updateHoses));
    document.querySelectorAll('[data-method-counted-input]').forEach((el) => el.addEventListener('input', updatePayments));
    updateHoses();
    updatePayments();
})();
</script>
@endif
@endsection
