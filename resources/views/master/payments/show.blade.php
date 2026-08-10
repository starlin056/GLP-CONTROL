@extends('layouts.master')
@section('title', 'Revisar orden · Master')
@section('heading', 'Revisión de pago')
@section('content')
@php($latestTransfer = $order->payments->flatMap(fn ($payment) => $payment->bankTransfer ? [$payment->bankTransfer] : [])->sortByDesc('id')->first())
<div class="mb-6 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
    <div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Orden comercial</p><h2 class="mt-1 break-all text-2xl font-black">{{ $order->uuid }}</h2><p class="mt-2 text-sm text-slate-500">{{ $order->created_at->format('d/m/Y H:i') }} · {{ ucfirst(str_replace('_', ' ', $order->status)) }}</p></div>
    <a href="{{ route('master.payments.index') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-center text-sm font-bold text-slate-600">Volver a órdenes</a>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="text-lg font-black">Cliente y empresa</h3>
        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-400">Administrador</dt><dd class="font-bold">{{ $order->customer_name }}</dd></div>
            <div><dt class="text-slate-400">Correo</dt><dd class="font-bold">{{ $order->customer_email }}</dd></div>
            <div><dt class="text-slate-400">Teléfono</dt><dd class="font-bold">{{ $order->customer_phone ?: '—' }}</dd></div>
            <div><dt class="text-slate-400">RNC</dt><dd class="font-bold">{{ $order->company_tax_id ?: '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-400">Empresa</dt><dd class="font-bold">{{ $order->company_legal_name }} · {{ $order->company_trade_name }}</dd></div>
            <div><dt class="text-slate-400">Estación</dt><dd class="font-bold">{{ $order->station_name }}</dd></div>
        </dl>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="text-lg font-black">Plan contratado</h3>
        <p class="mt-4 text-2xl font-black">{{ $order->plan_snapshot['name'] }}</p>
        <p class="mt-1 text-3xl font-black text-blue-700">RD$ {{ number_format((float) $order->total, 2) }}</p>
        <div class="mt-5 grid grid-cols-3 gap-3 text-center text-xs font-bold">
            <span class="rounded-xl bg-slate-50 p-3">{{ $order->plan_snapshot['billing_period_days'] }} días</span>
            <span class="rounded-xl bg-slate-50 p-3">{{ $order->plan_snapshot['max_users'] }} usuarios</span>
            <span class="rounded-xl bg-slate-50 p-3">{{ $order->plan_snapshot['max_stations'] }} estaciones</span>
        </div>
    </section>
</div>

@if ($latestTransfer)
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Transferencia bancaria</p><h3 class="mt-1 text-xl font-black">Referencia {{ $latestTransfer->reference }}</h3></div>
            <a target="_blank" rel="noopener" href="{{ route('master.payments.receipt', [$order, $latestTransfer->id]) }}" class="rounded-xl bg-blue-50 px-4 py-2.5 text-sm font-bold text-blue-700">Ver comprobante</a>
        </div>
        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-4">
            <div><dt class="text-slate-400">Banco</dt><dd class="font-bold">{{ $latestTransfer->bank_name }}</dd></div>
            <div><dt class="text-slate-400">Titular</dt><dd class="font-bold">{{ $latestTransfer->account_holder }}</dd></div>
            <div><dt class="text-slate-400">Fecha</dt><dd class="font-bold">{{ $latestTransfer->transferred_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt class="text-slate-400">Monto</dt><dd class="font-black {{ abs((float)$latestTransfer->amount - (float)$order->total) > .009 ? 'text-red-700' : 'text-emerald-700' }}">RD$ {{ number_format((float) $latestTransfer->amount, 2) }}</dd></div>
        </dl>

        @if ($latestTransfer->status === 'pending')
            <div class="mt-7 grid gap-5 lg:grid-cols-2">
                <form method="post" action="{{ route('master.payments.approve', $order) }}" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5">
                    @csrf
                    <h4 class="font-black text-emerald-900">Aprobar y activar licencia</h4>
                    <label class="mt-4">Observaciones<textarea name="review_notes" rows="2"></textarea></label>
                    <label class="mt-4">Contraseña Master<input type="password" name="admin_password" required autocomplete="current-password"></label>
                    <button class="mt-4 w-full rounded-xl bg-emerald-700 px-5 py-3 font-black text-white">Confirmar pago y activar</button>
                </form>
                <form method="post" action="{{ route('master.payments.reject', $order) }}" class="rounded-2xl border border-red-200 bg-red-50 p-5">
                    @csrf
                    <h4 class="font-black text-red-900">Rechazar comprobante</h4>
                    <label class="mt-4">Motivo<textarea name="review_notes" rows="2" required></textarea></label>
                    <label class="mt-4">Contraseña Master<input type="password" name="admin_password" required autocomplete="current-password"></label>
                    <button class="mt-4 w-full rounded-xl bg-red-700 px-5 py-3 font-black text-white">Rechazar y solicitar corrección</button>
                </form>
            </div>
        @else
            <div class="mt-6 rounded-xl bg-slate-50 p-4 text-sm"><b>Revisión:</b> {{ ucfirst($latestTransfer->status) }} · {{ $latestTransfer->review_notes ?: 'Sin observaciones' }}</div>
        @endif
    </section>
@else
    <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-6 text-sm font-bold text-amber-900">La orden aún no tiene un comprobante bancario.</div>
@endif

@if ($order->status === 'activated')
    <section class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-6 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-widest text-amber-700">Control posterior al pago</p>
        <h3 class="mt-1 text-xl font-black text-amber-950">Registrar incidencia financiera</h3>
        <p class="mt-2 max-w-3xl text-sm text-amber-900">Úselo solamente cuando el banco o la pasarela confirme un reembolso, contracargo o reverso. El sistema suspenderá la licencia, pero conservará usuarios, empresa, documentos e historial.</p>
        <form method="post" action="{{ route('master.payments.issue', $order) }}" class="mt-5 grid gap-4 lg:grid-cols-3">
            @csrf
            <label>Tipo
                <select name="action" required>
                    <option value="">Seleccione</option>
                    <option value="refunded">Reembolso confirmado</option>
                    <option value="chargeback">Contracargo / disputa</option>
                    <option value="reversed">Pago reversado</option>
                </select>
            </label>
            <label class="lg:col-span-2">Motivo y referencia bancaria
                <textarea name="notes" rows="2" minlength="10" maxlength="1000" required></textarea>
            </label>
            <label>Contraseña Master
                <input type="password" name="admin_password" required autocomplete="current-password">
            </label>
            <div class="flex items-end lg:col-span-2">
                <button class="w-full rounded-xl bg-amber-700 px-5 py-3 font-black text-white">Confirmar incidencia y suspender licencia</button>
            </div>
        </form>
    </section>
@elseif (in_array($order->status, ['refunded', 'disputed', 'reversed'], true))
    <section class="mt-6 rounded-2xl border border-red-200 bg-red-50 p-6">
        <p class="text-xs font-bold uppercase tracking-widest text-red-700">Incidencia financiera registrada</p>
        <h3 class="mt-1 text-xl font-black text-red-950">{{ ['refunded' => 'Pago reembolsado', 'disputed' => 'Contracargo en disputa', 'reversed' => 'Pago reversado'][$order->status] }}</h3>
        <p class="mt-2 text-sm text-red-900">La licencia está {{ $order->license?->status === 'suspended' ? 'suspendida' : 'sin estado activo' }}. La empresa y todos sus datos permanecen conservados.</p>
        @if ($order->notes)<p class="mt-4 whitespace-pre-line rounded-xl bg-white/70 p-4 text-sm text-red-950">{{ $order->notes }}</p>@endif
    </section>
@endif

@if ($order->events->isNotEmpty())
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="text-lg font-black">Trazabilidad de la orden</h3>
        <ol class="mt-4 divide-y divide-slate-100">
            @foreach ($order->events->sortByDesc('id') as $event)
                <li class="flex flex-col justify-between gap-1 py-3 text-sm sm:flex-row">
                    <span class="font-bold">{{ str($event->event_type)->replace('.', ' ')->headline() }}</span>
                    <time class="text-slate-500">{{ $event->processed_at?->format('d/m/Y H:i') ?? $event->created_at->format('d/m/Y H:i') }}</time>
                </li>
            @endforeach
        </ol>
    </section>
@endif
@endsection
