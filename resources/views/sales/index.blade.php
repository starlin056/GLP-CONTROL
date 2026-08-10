@extends('layouts.app')
@section('title', 'Punto de venta · GLP Control')
@section('heading', 'Punto de venta')
@section('content')
<div class="mb-7 flex flex-col justify-between gap-4 lg:flex-row lg:items-end"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Facturación de GLP</p><h1 class="mt-1 text-3xl font-black">Punto de venta</h1><p class="mt-2 text-sm text-slate-500">Factura por monto o galones y registra automáticamente inventario, cobro y comprobante.</p></div><a href="{{ route('cash.index') }}" class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white">Administrar turno y caja →</a></div>

@if(session('status'))<div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><p class="font-bold">No se registró la venta:</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if($inventoryGallons <= (float)$tank->minimum_reserve_gallons)
<div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center"><div><p class="font-black">Alerta de compra: reserva mínima alcanzada</p><p class="mt-1 text-sm">El inventario no debe bajar de {{ number_format((float)$tank->minimum_reserve_gallons,4) }} galones. El punto de venta permanecerá limitado hasta recibir una compra.</p></div><a href="{{ route('inventory.index') }}" class="shrink-0 rounded-xl bg-red-700 px-4 py-2.5 text-sm font-bold text-white">Configurar reserva</a></div>
@elseif((float)$tank->minimum_reserve_gallons > 0 && $inventoryGallons <= ((float)$tank->minimum_reserve_gallons * 1.25))
<div class="mb-6 flex flex-col justify-between gap-4 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900 sm:flex-row sm:items-center"><div><p class="font-black">Inventario próximo a la reserva</p><p class="mt-1 text-sm">Solo quedan {{ number_format($availableGallons,4) }} galones disponibles para vender. Programe la próxima compra.</p></div><a href="{{ route('purchases.index') }}" class="shrink-0 rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-bold text-white">Registrar compra</a></div>
@endif

<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <article class="rounded-2xl border border-blue-200 bg-blue-50 p-5"><p class="text-xs font-bold uppercase text-blue-700">Precio vigente</p><p class="mt-2 text-2xl font-black text-blue-950">{{ $station->sale_price_per_gallon ? 'RD$ '.number_format((float)$station->sale_price_per_gallon,4) : 'Sin configurar' }}</p><p class="text-xs text-blue-700">Por galón</p></article>
    <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5"><p class="text-xs font-bold uppercase text-emerald-700">Inventario actual</p><p class="mt-2 text-2xl font-black text-emerald-950">{{ number_format($inventoryGallons,4) }} gal</p><p class="text-xs text-emerald-700">Movimientos registrados</p></article>
    <article class="rounded-2xl border border-amber-200 bg-amber-50 p-5"><p class="text-xs font-bold uppercase text-amber-700">Disponible para vender</p><p class="mt-2 text-2xl font-black text-amber-950">{{ number_format($availableGallons,4) }} gal</p><p class="text-xs text-amber-700">Reserva mínima: {{ number_format((float)$tank->minimum_reserve_gallons,2) }} gal · <a class="font-bold underline" href="{{ route('inventory.index') }}">Configurar</a></p></article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Turno de caja</p><p class="mt-2 text-xl font-black {{ $activeShift ? 'text-emerald-700' : 'text-red-700' }}">{{ $activeShift?->shift_number ?? 'No abierto' }}</p><p class="text-xs text-slate-500">{{ $activeShift ? 'Responsable: '.$activeShift->opener->name : 'Abra un turno para facturar' }}</p></article>
</div>

@if(!$activeShift)
<div class="mb-7 rounded-3xl border border-red-200 bg-red-50 p-7"><h2 class="text-xl font-black text-red-950">El punto de venta está bloqueado</h2><p class="mt-2 text-sm text-red-800">No se puede facturar sin un turno abierto a nombre del cajero actual. Registre el fondo inicial y las lecturas de las cuatro mangueras.</p><a href="{{ route('cash.index') }}" class="mt-4 inline-block rounded-xl bg-red-700 px-4 py-3 text-sm font-bold text-white">Ir a abrir turno</a></div>
@elseif(!$station->sale_price_per_gallon || $documentTypes->isEmpty())
<div class="mb-7 rounded-3xl border border-amber-200 bg-amber-50 p-7"><h2 class="text-xl font-black text-amber-950">Falta configuración para vender</h2><p class="mt-2 text-sm text-amber-800">Debe existir un precio por galón y al menos una secuencia fiscal activa y vigente.</p><a href="{{ route('dispensers.index') }}" class="mt-4 inline-block rounded-xl bg-amber-700 px-4 py-3 text-sm font-bold text-white">Configurar precio</a></div>
@else
<section class="mb-7 overflow-hidden rounded-3xl border border-blue-200 bg-gradient-to-br from-white via-blue-50 to-slate-100 shadow-sm">
    <div class="border-b border-blue-100 bg-white/80 px-6 py-5"><h2 class="text-xl font-black">Registrar nueva venta</h2><p class="mt-1 text-sm text-slate-500">El sistema usará el precio vigente, emitirá el NCF y descontará los galones en una sola operación.</p></div>
    @php($documentLabels = ['E31' => 'Crédito fiscal', 'E32' => 'Consumo', 'E33' => 'Nota de débito', 'E34' => 'Nota de crédito', 'B15' => 'Gubernamental', 'E45' => 'Gubernamental electrónico'])
    <form id="sale-form" method="post" action="{{ route('sales.store') }}" class="grid gap-6 p-6 xl:grid-cols-[1.2fr_.8fr]">@csrf
        <input type="hidden" name="cash_shift_id" value="{{ $activeShift->id }}"><input id="sale-price" type="hidden" value="{{ $station->sale_price_per_gallon }}">
        <div class="grid gap-5 sm:grid-cols-2">
            <label>Manguera<select name="dispenser_id" required><option value="">Seleccione la manguera usada</option>@foreach($dispensers as $dispenser)<option value="{{ $dispenser->id }}" @selected(old('dispenser_id')==$dispenser->id)>{{ $dispenser->code }} · {{ $dispenser->tank?->name ?? 'Tanque principal' }}</option>@endforeach</select></label>
            <label>Vendido por<input type="hidden" name="operator_id" value="{{ auth()->id() }}"><div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm font-semibold text-slate-800"><span>{{ auth()->user()->name }} · {{ auth()->user()->role_label }}</span><span class="text-xs font-bold uppercase tracking-wide text-emerald-600">Sesión actual</span></div></label>
            <label>Facturar por<select id="quantity-mode" name="quantity_mode" required><option value="amount" @selected(old('quantity_mode')==='amount')>Monto en pesos</option><option value="gallons" @selected(old('quantity_mode')==='gallons')>Cantidad de galones</option></select></label>
            <label id="amount-field">Monto de la venta (RD$)<input id="sale-amount" name="sale_amount" type="number" min="0.01" step="0.01" value="{{ old('sale_amount') }}" placeholder="Ej. 2500.00"></label>
            <label id="gallons-field" class="hidden">Galones vendidos<input id="sale-gallons" name="gallons" type="number" min="0.0001" step="0.0001" value="{{ old('gallons') }}" placeholder="Ej. 15.5000"></label>
            <label>Método de pago<select id="payment-method" name="payment_method" required><option value="cash" @selected(old('payment_method')==='cash')>EFECTIVO</option><option value="card" @selected(old('payment_method')==='card')>TARJETA</option><option value="transfer" @selected(old('payment_method')==='transfer')>TRANSFERENCIA</option><option value="bonogas" @selected(old('payment_method')==='bonogas')>BONOGAS</option><option value="cheque" @selected(old('payment_method')==='cheque')>CHEQUE</option></select></label>
            <label id="received-field">Efectivo recibido<input id="amount-received" name="amount_received" type="number" min="0" step="0.01" value="{{ old('amount_received') }}" placeholder="Ej. 3000.00"></label>
            <label id="payment-reference-field" class="hidden">Código o número del pago<input id="payment-reference" name="payment_reference" value="{{ old('payment_reference') }}" placeholder="Transferencia o cheque" maxlength="100"><span id="payment-reference-help" class="mt-1 block text-xs font-normal text-slate-500">Se conserva como evidencia de la operación.</span></label>
            <label>Tipo de comprobante<select id="document-type" name="document_type" required>@foreach($documentTypes as $authorization)<option value="{{ $authorization->document_type }}" data-government="{{ in_array($authorization->document_type, ['B15','E45'], true) ? '1' : '0' }}" @selected(old('document_type','E32')===$authorization->document_type)>{{ $authorization->document_type }} · {{ $documentLabels[$authorization->document_type] ?? 'Comprobante fiscal' }} · {{ $authorization->remaining_count }} disponibles</option>@endforeach</select><span class="mt-1 block text-xs font-normal text-slate-500">Para una entidad pública use B15 o E45 con su RNC.</span></label>
            <input id="customer-tax-profile-id" type="hidden" name="customer_tax_profile_id" value="{{ old('customer_tax_profile_id') }}">
            <label>Cliente<input id="customer-name" name="customer_name" value="{{ old('customer_name','Consumidor final') }}" placeholder="Ej. Ministerio ABC o Consumidor final" maxlength="180"><span id="customer-profile-status" class="mt-1 block text-xs font-normal text-slate-500">E32 no requiere identificación. E31 y B15/E45 consultan el RNC.</span></label>
            <label>RNC o cédula<input id="customer-tax-id" name="customer_tax_id" value="{{ old('customer_tax_id') }}" placeholder="RNC: 401-01006-2 · Cédula: 001-1234567-8" maxlength="30"><span id="customer-tax-help" class="mt-1 block text-xs font-normal text-slate-500">Introduzca el RNC y salga del campo para consultar.</span></label>
        </div>
        <aside class="rounded-3xl bg-slate-950 p-6 text-white">
            <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Resumen de cobro</p>
            <dl class="mt-6 space-y-4"><div class="flex justify-between"><dt class="text-slate-400">Precio/galón</dt><dd class="font-bold">RD$ {{ number_format((float)$station->sale_price_per_gallon,4) }}</dd></div><div class="flex justify-between"><dt class="text-slate-400">Galones</dt><dd id="summary-gallons" class="font-bold">0.0000</dd></div><div class="flex justify-between border-t border-white/10 pt-4"><dt class="text-slate-300">Total</dt><dd id="summary-total" class="text-3xl font-black">RD$ 0.00</dd></div><div class="flex justify-between"><dt class="text-slate-400">Cambio</dt><dd id="summary-change" class="font-bold text-emerald-400">RD$ 0.00</dd></div></dl>
            <button class="mt-7 w-full rounded-xl bg-emerald-500 px-4 py-4 font-black text-slate-950 hover:bg-emerald-400">Facturar y confirmar venta</button><p class="mt-3 text-center text-xs text-slate-400">Esta acción crea factura, cobro y salida de inventario.</p>
        </aside>
    </form>
</section>
@endif

<section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 p-6"><h2 class="text-lg font-black">Ventas registradas</h2><p class="text-sm text-slate-500">Historial trazable; las anulaciones conservan la operación original.</p></div><div class="overflow-x-auto"><table class="min-w-full"><thead class="bg-slate-50"><tr><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Venta / NCF</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Manguera</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Galones</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Total</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Pago</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Estado</th><th class="px-5 py-3 text-right text-xs font-bold uppercase text-slate-500">Acción</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse($sales as $sale)<tr><td class="px-5 py-4"><p class="font-bold">{{ $sale->sale_number }}</p><p class="text-xs text-slate-500">{{ $sale->invoice?->ncf ?? 'Sin NCF' }} · {{ $sale->sold_at->format('d/m/Y H:i') }}</p></td><td class="px-5 py-4 text-sm font-semibold">{{ $sale->dispenser->code }}</td><td class="px-5 py-4 text-sm">{{ number_format((float)$sale->gallons,4) }}</td><td class="px-5 py-4 text-sm font-bold">RD$ {{ number_format((float)$sale->total,2) }}</td><td class="px-5 py-4 text-sm">{{ ['cash'=>'Efectivo','card'=>'Tarjeta','transfer'=>'Transferencia','bonogas'=>'BONOGAS','cheque'=>'Cheque'][$sale->payment_method] ?? $sale->payment_method }}@if($sale->payment_reference)<span class="block text-xs text-slate-500">Código: {{ $sale->payment_reference }}</span>@endif</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $sale->status==='completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">{{ $sale->status==='completed' ? 'Completada' : 'Anulada' }}</span></td><td class="px-5 py-4 text-right"><a href="{{ route('sales.show',$sale) }}" class="text-sm font-bold text-blue-700">Ver factura</a></td></tr>@empty<tr><td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500">Todavía no hay ventas registradas.</td></tr>@endforelse</tbody></table></div>@if($sales->hasPages())<div class="border-t border-slate-100 p-5">{{ $sales->links() }}</div>@endif</section>

@if($activeShift && $station->sale_price_per_gallon && $documentTypes->isNotEmpty())
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const mode = document.querySelector('#quantity-mode'), price = Number(document.querySelector('#sale-price')?.value || 0);
    const amount = document.querySelector('#sale-amount'), gallons = document.querySelector('#sale-gallons'), payment = document.querySelector('#payment-method'), received = document.querySelector('#amount-received');
    const amountField = document.querySelector('#amount-field'), gallonsField = document.querySelector('#gallons-field'), receivedField = document.querySelector('#received-field'), referenceField = document.querySelector('#payment-reference-field'), reference = document.querySelector('#payment-reference');
    const documentType = document.querySelector('#document-type'), customerTaxId = document.querySelector('#customer-tax-id'), customerName = document.querySelector('#customer-name'), customerProfileId = document.querySelector('#customer-tax-profile-id'), customerProfileStatus = document.querySelector('#customer-profile-status');
    const update = () => {
        const byAmount = mode.value === 'amount'; amountField.classList.toggle('hidden', !byAmount); gallonsField.classList.toggle('hidden', byAmount);
        amount.required = byAmount; gallons.required = !byAmount;
        const total = byAmount ? Number(amount.value || 0) : Number(gallons.value || 0) * price;
        const qty = byAmount && price > 0 ? total / price : Number(gallons.value || 0);
        const isCash = payment.value === 'cash'; const needsReference = ['transfer', 'cheque'].includes(payment.value); const isGovernmentDocument = documentType.selectedOptions[0]?.dataset.government === '1';
        receivedField.classList.toggle('hidden', !isCash); received.required = isCash;
        referenceField.classList.toggle('hidden', !needsReference); reference.required = needsReference;
        if (needsReference) document.querySelector('#payment-reference-help').textContent = payment.value === 'cheque' ? 'Registre el código o número visible del cheque.' : 'Registre el código o número de la transferencia.';
        const requiresCustomer = ['E31', 'B15', 'E45'].includes(documentType.value);
        customerTaxId.required = requiresCustomer; customerName.required = requiresCustomer;
        document.querySelector('#customer-tax-help').textContent = requiresCustomer ? 'El RNC/cédula se verificará en línea antes de emitir.' : 'E32 se emite a consumidor final.';
        document.querySelector('#summary-gallons').textContent = qty.toFixed(4);
        document.querySelector('#summary-total').textContent = `RD$ ${total.toFixed(2)}`;
        document.querySelector('#summary-change').textContent = `RD$ ${Math.max(0, Number(received.value || 0) - total).toFixed(2)}`;
    };
    [mode, amount, gallons, payment, received, reference, documentType].forEach(el => { el?.addEventListener('input', update); el?.addEventListener('change', update); });
    let lookupTimer;
    const lookupRnc = async () => {
        const normalized = customerTaxId.value.replace(/\D/g, '');
        if (!['E31', 'B15', 'E45'].includes(documentType.value) || ![9, 11].includes(normalized.length)) return;
        customerProfileStatus.textContent = 'Consultando RNC…'; customerProfileStatus.className = 'mt-1 block text-xs font-normal text-blue-700';
        try {
            const response = await fetch(`{{ route('sales.customer-rnc') }}?customer_tax_id=${encodeURIComponent(normalized)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'No fue posible verificar el RNC.');
            customerTaxId.value = result.tax_id;
            customerName.value = result.legal_name;
            customerName.readOnly = true;
            customerProfileId.value = result.id;
            customerProfileStatus.textContent = `RNC verificado · ${result.tax_status || 'Estado consultado'}`;
            customerProfileStatus.className = 'mt-1 block text-xs font-normal text-emerald-700';
        } catch (error) {
            customerProfileId.value = '';
            customerName.readOnly = false;
            customerProfileStatus.textContent = error.message || 'No fue posible verificar el RNC.';
            customerProfileStatus.className = 'mt-1 block text-xs font-normal text-red-700';
        }
    };
    customerTaxId?.addEventListener('blur', lookupRnc);
    customerTaxId?.addEventListener('input', () => { customerProfileId.value = ''; customerName.readOnly = false; clearTimeout(lookupTimer); lookupTimer = setTimeout(lookupRnc, 700); });
    documentType?.addEventListener('change', () => { customerProfileId.value = ''; customerName.readOnly = false; update(); if (documentType.value === 'E32') { customerName.value = 'Consumidor final'; customerTaxId.value = ''; } });
    update();
})();
</script>
@endif
@endsection
