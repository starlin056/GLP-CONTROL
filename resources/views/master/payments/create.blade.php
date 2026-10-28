@extends('layouts.master')
@section('title', 'Registrar pago manual — Master')
@section('heading', 'Registrar pago manual')

@section('content')
@php
    $field = 'mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100';
    $label = 'text-xs font-bold uppercase tracking-wide text-slate-500';
@endphp

<div class="mb-6 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
    <div>
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Nuevo ingreso</p>
        <h2 class="mt-1 text-2xl font-black">Registrar pago y renovar licencia</h2>
        <p class="mt-2 max-w-2xl text-sm text-slate-500">Registra un pago recibido directamente y renueva la licencia por un mes o por un año, según el cobro elegido.</p>
    </div>
    <a href="{{ route('master.payments.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-center text-sm font-bold text-slate-600 transition hover:bg-slate-100">Volver a pagos</a>
</div>

@if ($errors->any())
    <div class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-800">
        <p class="font-black">Revisa los siguientes puntos:</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ route('master.payments.store') }}" method="POST" enctype="multipart/form-data" id="manual-payment-form" class="grid gap-6 lg:grid-cols-3">
    @csrf

    <div class="space-y-6 lg:col-span-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-lg font-black">1. Cliente y plan</h3>
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                <label class="block md:col-span-2">
                    <span class="{{ $label }}">Empresa</span>
                    <select name="company_id" required class="{{ $field }}">
                        <option value="">Selecciona una empresa…</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected(old('company_id') == $company->id)>
                                {{ $company->legal_name }}{{ $company->trade_name ? ' ('.$company->trade_name.')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="block md:col-span-2">
                    <span class="{{ $label }}">Plan comercial contratado</span>
                    <select name="commercial_plan_id" id="plan-select" required class="{{ $field }}">
                        <option value="">Selecciona el plan…</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" data-price="{{ $plan->price }}" data-annual-price="{{ $plan->listedAnnualPrice() }}" data-monthly-days="{{ $plan->monthlyDays() }}" data-name="{{ $plan->name }}" @selected(old('commercial_plan_id') == $plan->id)>
                                {{ $plan->name }} — RD$ {{ number_format((float) $plan->price, 2) }}/mes · RD$ {{ number_format($plan->listedAnnualPrice(), 2) }}/año
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="block md:col-span-2">
                    <span class="{{ $label }}">Tipo de cobro</span>
                    <select name="billing_cycle" id="billing-cycle" class="{{ $field }}">
                        <option value="monthly" @selected(old('billing_cycle', 'monthly') === 'monthly')>Mensual</option>
                        <option value="annual" @selected(old('billing_cycle') === 'annual')>Anual (365 días)</option>
                    </select>
                </label>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-lg font-black">2. Pago recibido</h3>
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                <label class="block">
                    <span class="{{ $label }}">Monto realmente pagado (RD$)</span>
                    <input type="number" step="0.01" min="0" name="amount_paid" id="amount-input" value="{{ old('amount_paid') }}" required placeholder="Ej. 800.00" class="{{ $field }}">
                    <span class="mt-1 block text-xs text-slate-400">Si es menor al precio del plan, la diferencia se registra como descuento.</span>
                </label>
                <label class="block">
                    <span class="{{ $label }}">Referencia bancaria</span>
                    <input type="text" name="reference" value="{{ old('reference') }}" maxlength="255" placeholder="N.º de transferencia (opcional)" class="{{ $field }}">
                </label>
                <label class="block md:col-span-2">
                    <span class="{{ $label }}">Comprobante (JPG, PNG o PDF · máx. 5 MB)</span>
                    <input type="file" name="receipt" required accept=".png,.jpg,.jpeg,.pdf" class="mt-1 block w-full cursor-pointer rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3 text-sm text-slate-600 file:mr-4 file:cursor-pointer file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-bold file:text-white hover:file:bg-blue-700">
                </label>
                <label class="block md:col-span-2">
                    <span class="{{ $label }}">Notas internas (motivo del descuento, acuerdo, etc.)</span>
                    <textarea name="notes" rows="3" maxlength="1000" placeholder="Ej. Primer cliente: acordado RD$ 800 mensual como bono." class="{{ $field }}">{{ old('notes') }}</textarea>
                </label>
            </div>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:sticky lg:top-6">
            <h3 class="text-lg font-black">Resumen</h3>
            <dl class="mt-5 space-y-3 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">Plan</dt><dd id="sum-plan" class="text-right font-bold">—</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">Precio de lista</dt><dd id="sum-price" class="font-bold">RD$ 0.00</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">Descuento</dt><dd id="sum-discount" class="font-bold text-amber-600">RD$ 0.00</dd></div>
                <div class="flex justify-between gap-3 border-t border-slate-200 pt-3 text-base"><dt class="font-black">Total cobrado</dt><dd id="sum-total" class="font-black text-emerald-600">RD$ 0.00</dd></div>
            </dl>
            <p id="renewal-note" class="mt-4 rounded-xl bg-blue-50 p-3 text-xs font-semibold text-blue-800">Al registrar, la licencia se renueva un mes y se envía la confirmación por correo.</p>

            <label class="mt-5 block">
                <span class="{{ $label }}">Contraseña Master (autorización)</span>
                <input type="password" name="admin_password" required autocomplete="current-password" class="{{ $field }}">
            </label>

            <button type="submit" class="mt-5 w-full rounded-xl bg-blue-600 px-4 py-3 text-sm font-bold text-white shadow-xs transition hover:bg-blue-700">Registrar y aprobar pago</button>
        </section>
    </aside>
</form>

<script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        const plan = document.getElementById('plan-select');
        const cycle = document.getElementById('billing-cycle');
        const amount = document.getElementById('amount-input');
        const money = (n) => 'RD$ ' + Number(n || 0).toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const listPrice = () => {
            const option = plan.options[plan.selectedIndex];
            return parseFloat((cycle.value === 'annual' ? option?.dataset.annualPrice : option?.dataset.price) || 0);
        };
        const update = () => {
            const option = plan.options[plan.selectedIndex];
            const price = listPrice();
            const paid = parseFloat(amount.value || 0);
            const days = cycle.value === 'annual' ? 365 : (option?.dataset.monthlyDays || 30);
            document.getElementById('sum-plan').textContent = option?.dataset.name || '—';
            document.getElementById('sum-price').textContent = money(price);
            document.getElementById('sum-discount').textContent = money(Math.max(0, price - paid));
            document.getElementById('sum-total').textContent = money(paid);
            document.getElementById('renewal-note').textContent = `Al registrar, la licencia se renueva ${days} días y se envía la confirmación por correo.`;
        };
        plan.addEventListener('change', () => {
            amount.value = listPrice() || '';
            update();
        });
        cycle.addEventListener('change', () => {
            amount.value = listPrice() || '';
            update();
        });
        amount.addEventListener('input', update);
        update();
    })();
</script>
@endsection
