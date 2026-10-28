@extends('layouts.app')
@section('title', isset($quote) ? 'Editar cotización' : 'Nueva cotización')
@section('heading', 'Cotización')
@section('content')
@php
    $line = isset($quote) ? $quote->items->first() : null;
    $savedGross = $line ? (float) $line->quantity * (float) $line->unit_price : 0;
    $savedPercent = $savedGross > 0 ? round(((float) $line->discount_amount / $savedGross) * 100, 2) : 0;
@endphp
<div class="mb-6">
    <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Comercial</p>
    <h1 class="mt-1 text-3xl font-black">{{ isset($quote) ? $quote->number : 'Nueva cotización' }}</h1>
    <p class="mt-1 text-sm text-slate-500">Gas propano al precio de venta de la estación. El descuento es un porcentaje y el ITBIS sale de la configuración.</p>
</div>
@if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif
@if($salePrice <= 0)
    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Configure el precio de venta por galón antes de cotizar.</div>
@endif
<form method="post" action="{{ isset($quote) ? route('quotes.update', $quote) : route('quotes.store') }}" class="grid gap-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm xl:grid-cols-[1.2fr_.8fr]">
    @csrf @if(isset($quote)) @method('PUT') @endif
    <input type="hidden" name="items[0][item_type]" value="fuel">
    <input type="hidden" name="items[0][description]" value="Gas propano">
    <input type="hidden" name="items[0][unit]" value="gal">
    <input id="quote-price" type="hidden" name="items[0][unit_price]" value="{{ $salePrice }}">
    <input id="quote-tax" type="hidden" name="items[0][tax_rate]" value="{{ $taxRate }}">
    <div class="space-y-4">
        <label class="block text-sm font-semibold text-slate-700">Cliente
            <select name="customer_id" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
                <option value="">Consumidor final</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" @selected(old('customer_id', $quote->customer_id ?? null) == $customer->id)>{{ $customer->legal_name }}{{ $customer->tax_id ? ' · '.$customer->tax_id : '' }}</option>
                @endforeach
            </select>
        </label>
        <div class="grid gap-4 md:grid-cols-3">
            <label class="text-sm font-semibold text-slate-700">Vigencia<input type="date" name="valid_until" value="{{ old('valid_until', isset($quote) ? $quote->valid_until?->toDateString() : now()->addDays(15)->toDateString()) }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">Condición
                <select name="payment_terms" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
                    <option value="cash">Contado</option>
                    <option value="credit" @selected(old('payment_terms', $quote->payment_terms ?? '') === 'credit')>Crédito</option>
                </select>
            </label>
            <label class="text-sm font-semibold text-slate-700">Días de crédito<input type="number" min="0" name="credit_days" value="{{ old('credit_days', $quote->credit_days ?? 0) }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm"></label>
        </div>
        <div class="grid gap-4 rounded-2xl bg-slate-50 p-4 md:grid-cols-2">
            <div class="text-sm"><p class="font-semibold text-slate-700">Producto</p><p class="mt-2 font-black text-slate-900">Gas propano</p></div>
            <div class="text-sm"><p class="font-semibold text-slate-700">Precio de venta</p><p class="mt-2 font-black text-slate-900">RD$ {{ number_format($salePrice, 4) }} / gal</p></div>
            <label class="text-sm font-semibold text-slate-700">Galones<input id="quote-gallons" name="items[0][quantity]" type="number" min="0.0001" step="0.0001" value="{{ old('items.0.quantity', $line->quantity ?? '') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm"></label>
            <label class="text-sm font-semibold text-slate-700">Descuento %<input id="quote-discount" name="items[0][discount_percent]" type="number" min="0" max="100" step="0.01" value="{{ old('items.0.discount_percent', $savedPercent) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm"></label>
            <div class="text-sm md:col-span-2"><p class="font-semibold text-slate-700">ITBIS configurado</p><p class="mt-2 font-black text-slate-900">{{ number_format($taxRate, 2) }}%</p></div>
        </div>
        <label class="block text-sm font-semibold text-slate-700">Notas<textarea name="notes" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">{{ old('notes', $quote->notes ?? '') }}</textarea></label>
    </div>
    <aside class="rounded-3xl bg-slate-950 p-6 text-white">
        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Cálculo</p>
        <dl class="mt-6 space-y-3 text-sm">
            <div class="flex justify-between"><dt class="text-slate-400">Importe</dt><dd id="quote-gross" class="font-bold">RD$ 0.00</dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Descuento</dt><dd id="quote-discount-amount" class="font-bold">RD$ 0.00</dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Subtotal</dt><dd id="quote-net" class="font-bold">RD$ 0.00</dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">ITBIS</dt><dd id="quote-tax-amount" class="font-bold">RD$ 0.00</dd></div>
            <div class="flex justify-between border-t border-white/10 pt-4"><dt>Total</dt><dd id="quote-total" class="text-3xl font-black">RD$ 0.00</dd></div>
        </dl>
        <button class="mt-7 w-full rounded-xl bg-blue-500 px-4 py-4 font-black text-white hover:bg-blue-400" @disabled($salePrice <= 0)>Guardar borrador</button>
    </aside>
</form>
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const price = Number(document.querySelector('#quote-price')?.value || 0);
    const taxRate = Number(document.querySelector('#quote-tax')?.value || 0);
    const gallons = document.querySelector('#quote-gallons');
    const discount = document.querySelector('#quote-discount');
    const money = (value) => `RD$ ${value.toFixed(2)}`;
    const update = () => {
        const quantity = Number(gallons?.value || 0);
        const percent = Math.min(100, Math.max(0, Number(discount?.value || 0)));
        const gross = quantity * price;
        const discountAmount = gross * percent / 100;
        const charged = Math.max(0, gross - discountAmount);
        const net = taxRate > 0 ? charged / (1 + taxRate / 100) : charged;
        document.querySelector('#quote-gross').textContent = money(gross);
        document.querySelector('#quote-discount-amount').textContent = money(discountAmount);
        document.querySelector('#quote-net').textContent = money(net);
        document.querySelector('#quote-tax-amount').textContent = money(charged - net);
        document.querySelector('#quote-total').textContent = money(charged);
    };
    [gallons, discount].forEach((field) => field?.addEventListener('input', update));
    update();
})();
</script>
@endsection
