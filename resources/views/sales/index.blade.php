@extends('layouts.app')
@section('title', 'Punto de venta · GLP Control')
@section('heading', 'Punto de venta')
@section('content')
@php
    $tankStatus = $tankGauge['status'] ?? 'unconfigured';
    $tankConfigured = (bool) ($tankGauge['is_configured'] ?? false);
    $documentLabels = [
        'E31' => 'Crédito fiscal',
        'E32' => 'Consumo',
        'E33' => 'Nota de débito',
        'E34' => 'Nota de crédito',
        'E44' => 'Regímenes especiales',
        'E45' => 'Gubernamental electrónico',
        'E46' => 'Exportaciones',
        'B01' => 'Crédito fiscal (Contingencia)',
        'B02' => 'Consumo (Contingencia)',
        'B14' => 'Regímenes especiales (Contingencia)',
        'B15' => 'Gubernamental',
    ];
    $paymentLabels = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'bonogas' => 'BONOGAS', 'cheque' => 'Cheque'];
    $hasSalesFilters = request()->hasAny(['search', 'status', 'from', 'to']);
    $selectedDoc = old('document_type', $documentTypes->firstWhere('document_type', 'E32')?->document_type ?? $documentTypes->first()?->document_type ?? 'E32');
    $openFiscalDetails = in_array($selectedDoc, ['E31', 'B01', 'E44', 'B14', 'B15', 'E45', 'E46'], true)
        || filled(old('customer_tax_id'))
        || filled(old('customer_email'))
        || filled(old('foreign_tax_id'))
        || (old('customer_name') && old('customer_name') !== 'Consumidor final');
@endphp

<x-page-header
    eyebrow="Facturación de GLP"
    title="Punto de venta"
    description="Factura por monto o galones y registra automáticamente inventario, cobro y comprobante."
>
    <x-slot:meta>
        <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-black text-blue-900">
            Precio: {{ $station->sale_price_per_gallon ? 'RD$ '.number_format((float) $station->sale_price_per_gallon, 4).'/gal' : 'Sin configurar' }}
        </span>
        <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-extrabold {{ $activeShift ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800' }}">
            <span class="h-1.5 w-1.5 rounded-full {{ $activeShift ? 'bg-emerald-500' : 'bg-red-600' }}" aria-hidden="true"></span>
            Turno: {{ $activeShift?->shift_number ?? 'No abierto' }}
        </span>
        @if(isset($fiscalUsage) && $fiscalUsage['included'] > 0)
            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold {{ $fiscalUsage['is_limit_reached'] ? ($fiscalUsage['allow_overage'] ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') : 'bg-slate-100 text-slate-700' }}">
                Comprobantes: {{ $fiscalUsage['used'] }} / {{ $fiscalUsage['included'] }}
                @if($fiscalUsage['extra'] > 0) (+{{ $fiscalUsage['extra'] }} extras) @endif
            </span>
        @endif
    </x-slot:meta>
    <x-slot:actions>
        @can('reports.view')
            <a href="{{ route('invoice-exports.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-2xs hover:bg-slate-50 sm:text-sm">
                <x-icon name="download" class="h-4 w-4"/>
                <span>Exportar</span>
            </a>
        @endcan
        @can('cash.view')
            <a href="{{ route('cash.index') }}" class="inline-flex min-h-11 items-center rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 sm:text-sm">Turno y caja →</a>
        @endcan
    </x-slot:actions>
</x-page-header>

@if(session('status'))<div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">✓ {{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"><p class="font-bold">No se registró la venta:</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

{{-- Avisos que impiden vender: siempre visibles primero --}}
@if(!$tankConfigured)
    <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center" role="alert">
        <div>
            <p class="font-black text-red-950">Tanque principal sin configurar</p>
            <p class="mt-1 text-sm text-red-800">Configure el tanque y su capacidad operativa antes de facturar combustible.</p>
        </div>
        @can('inventory.view')
            <a href="{{ route('inventory.index') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-red-700 px-4 py-2.5 text-sm font-bold text-white">Configurar tanque</a>
        @endcan
    </div>
@elseif(!$activeShift)
    <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center" role="alert">
        <div>
            <h2 class="text-lg font-black text-red-950">El punto de venta está bloqueado</h2>
            <p class="mt-1 text-sm text-red-800">No se puede facturar sin un turno abierto a nombre del cajero actual. Registre el fondo inicial y las lecturas de las mangueras.</p>
        </div>
        @can('cash.view')
            <a href="{{ route('cash.index') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-red-700 px-5 py-2.5 text-sm font-black text-white hover:bg-red-800">Ir a abrir turno</a>
        @endcan
    </div>
@elseif(!$station->sale_price_per_gallon || $documentTypes->isEmpty())
    <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-900 sm:flex-row sm:items-center" role="alert">
        <div>
            <h2 class="text-lg font-black text-amber-950">Falta configuración para vender</h2>
            <p class="mt-1 text-sm text-amber-800">Debe existir un precio por galón y al menos una secuencia fiscal activa y vigente.</p>
        </div>
        <a href="{{ route('dispensers.index') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-bold text-white">Configurar precio</a>
    </div>
@endif

@if(isset($fiscalUsage) && ($fiscalUsage['is_hard_limit_reached'] ?? false))
    <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center" role="alert">
        <div>
            <p class="font-black text-red-950">Tope máximo mensual de comprobantes alcanzado</p>
            <p class="mt-1 text-sm text-red-800">{{ $fiscalUsage['warning_message'] ?: 'Su empresa alcanzó el tope máximo mensual asignado a su licencia. Contacte soporte o amplíe su plan para continuar facturando.' }}</p>
        </div>
        <a href="{{ route('license.pay') }}" class="shrink-0 rounded-xl bg-red-700 px-4 py-2.5 text-center text-sm font-bold text-white">Ampliar plan</a>
    </div>
@elseif(isset($fiscalUsage) && $fiscalUsage['included'] > 0 && $fiscalUsage['is_limit_reached'])
    @if(!$fiscalUsage['allow_overage'])
        <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-5 text-red-900 sm:flex-row sm:items-center" role="alert">
            <div>
                <p class="font-black text-red-950">Límite de facturación fiscal alcanzado</p>
                <p class="mt-1 text-sm text-red-800">Su empresa alcanzó el límite de {{ $fiscalUsage['included'] }} comprobantes fiscales asignados a su plan.</p>
            </div>
            <a href="{{ route('license.pay') }}" class="shrink-0 rounded-xl bg-red-700 px-4 py-2.5 text-center text-sm font-bold text-white">Renovar / Ampliar plan</a>
        </div>
    @else
        <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-900 sm:flex-row sm:items-center" role="status">
            <div>
                <p class="font-black text-amber-950">Emisión fiscal con cargo excedente</p>
                <p class="mt-0.5 text-xs sm:text-sm text-amber-800">Cada comprobante adicional tiene un costo de RD$ {{ number_format($fiscalUsage['extra_price'], 2) }}.</p>
            </div>
            <span class="shrink-0 rounded-xl bg-amber-200 px-3 py-1.5 text-xs font-black text-amber-900">+{{ $fiscalUsage['extra'] }} extras · RD$ {{ number_format($fiscalUsage['extra_amount'], 2) }}</span>
        </div>
    @endif
@elseif(isset($fiscalUsage) && !empty($fiscalUsage['warning_message']))
    <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-900" role="status">
        {{ $fiscalUsage['warning_message'] }}
    </div>
@endif

@if($tankConfigured && $tankStatus === 'critical')
    <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-red-300 bg-red-50 p-4 text-red-900 sm:flex-row sm:items-center" role="alert">
        <div>
            <p class="font-black">Alerta de compra: {{ ($tankGauge['is_empty'] ?? false) ? 'tanque vacío' : 'reserva mínima alcanzada' }}</p>
            <p class="mt-0.5 text-xs sm:text-sm">El inventario no debe bajar de {{ number_format((float) $tankGauge['minimum_reserve_gallons'], 4) }} galones. El punto de venta permanecerá limitado hasta recibir una compra.</p>
        </div>
        @can('inventory.view')
            <a href="{{ route('inventory.index') }}" class="shrink-0 rounded-xl bg-red-700 px-4 py-2 text-center text-xs font-bold text-white sm:text-sm">Configurar reserva</a>
        @endcan
    </div>
@elseif($tankConfigured && $tankStatus === 'low')
    <div class="mb-5 flex flex-col justify-between gap-4 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-900 sm:flex-row sm:items-center" role="status">
        <div>
            <p class="font-black">Reponer pronto: punto de pedido alcanzado ({{ number_format((float) $tankGauge['reorder_point_gallons'], 0) }} gal)</p>
            <p class="mt-0.5 text-xs sm:text-sm">Quedan {{ number_format($availableGallons, 4) }} galones disponibles para vender. Programe la próxima compra.</p>
        </div>
        @can('purchases.view')
            <a href="{{ route('purchases.index') }}" class="shrink-0 rounded-xl bg-amber-700 px-4 py-2 text-center text-xs font-bold text-white sm:text-sm">Registrar compra</a>
        @endcan
    </div>
@endif

{{-- Franja compacta de tanque 3D (mismo estado que Dashboard e Inventario) --}}
<div class="mb-5">
    <x-tank-gauge :gauge="$tankGauge" variant="compact" />
</div>

@if($tankConfigured && $activeShift && $station->sale_price_per_gallon && $documentTypes->isNotEmpty())
<section class="mb-7 overflow-hidden rounded-3xl border border-blue-200 bg-gradient-to-br from-white via-blue-50/40 to-slate-50 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-blue-100 bg-white/90 px-5 py-4 sm:px-6">
        <div>
            <h2 class="text-lg font-black text-slate-900 sm:text-xl">Registrar nueva venta</h2>
            <p class="text-xs text-slate-500">Vendedor: <strong class="text-slate-700">{{ auth()->user()->name }}</strong> · {{ auth()->user()->role_label }}</p>
        </div>
        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700">Sesión actual</span>
    </div>

    <form id="sale-form" method="post" action="{{ route('sales.store') }}" class="grid gap-5 p-4 sm:p-6 xl:grid-cols-[1.25fr_.75fr]">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $saleIdempotencyKey) }}">
        <input type="hidden" name="cash_shift_id" value="{{ $activeShift->id }}">
        <input type="hidden" name="operator_id" value="{{ auth()->id() }}">
        <input id="sale-price" type="hidden" value="{{ $station->sale_price_per_gallon }}">
        <input id="customer-tax-profile-id" type="hidden" name="customer_tax_profile_id" value="{{ old('customer_tax_profile_id') }}">

        <div class="space-y-4">
            {{-- 1. Manguera y modo de venta --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="min-w-0">Manguera *
                    <select id="sale-dispenser" name="dispenser_id" required>
                        <option value="">Seleccione la manguera usada</option>
                        @foreach($dispensers as $dispenser)
                            <option value="{{ $dispenser->id }}" @selected(old('dispenser_id', $dispensers->count() === 1 ? $dispensers->first()->id : '') == $dispenser->id)>
                                {{ $dispenser->code }} · {{ $dispenser->tank?->name ?? 'Tanque principal' }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label class="min-w-0">Facturar por
                    <select id="quantity-mode" name="quantity_mode" required>
                        <option value="amount" @selected(old('quantity_mode', 'amount') === 'amount')>Monto en pesos (RD$)</option>
                        <option value="gallons" @selected(old('quantity_mode') === 'gallons')>Cantidad de galones</option>
                    </select>
                </label>
            </div>

            {{-- 2. Importe o galones (prioritario) --}}
            <div class="rounded-2xl border border-blue-200/80 bg-white p-4 shadow-2xs">
                <label id="amount-field">Monto de la venta (RD$)
                    <input id="sale-amount" name="sale_amount" type="number" inputmode="decimal" min="0.01" step="0.01" value="{{ old('sale_amount') }}" placeholder="Ej. 2000.00" class="text-lg font-black">
                </label>
                <div id="quick-amount-chips" class="mt-2.5 flex flex-wrap gap-1.5">
                    @foreach([500, 1000, 2000, 3000, 5000] as $preset)
                        <button type="button" data-quick-amount="{{ $preset }}" class="min-h-9 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-extrabold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                            RD$ {{ number_format($preset) }}
                        </button>
                    @endforeach
                </div>
                <label id="gallons-field" class="hidden">Galones vendidos
                    <input id="sale-gallons" name="gallons" type="number" inputmode="decimal" min="0.0001" step="0.0001" value="{{ old('gallons') }}" placeholder="Ej. 15.5000" class="text-lg font-black">
                </label>
            </div>

            {{-- 3. Método de pago y campo condicional --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="min-w-0">Método de pago
                    <select id="payment-method" name="payment_method" required>
                        <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>EFECTIVO</option>
                        <option value="card" @selected(old('payment_method') === 'card')>TARJETA</option>
                        <option value="transfer" @selected(old('payment_method') === 'transfer')>TRANSFERENCIA</option>
                        <option value="bonogas" @selected(old('payment_method') === 'bonogas')>BONOGAS</option>
                        <option value="cheque" @selected(old('payment_method') === 'cheque')>CHEQUE</option>
                    </select>
                </label>
                <label id="received-field" class="min-w-0">Efectivo recibido (RD$)
                    <input id="amount-received" name="amount_received" type="number" inputmode="decimal" min="0" step="0.01" value="{{ old('amount_received') }}" placeholder="Ej. 2000.00">
                </label>
                <label id="payment-reference-field" class="hidden min-w-0">Código o número del pago
                    <input id="payment-reference" name="payment_reference" value="{{ old('payment_reference') }}" placeholder="Transferencia o cheque" maxlength="100">
                    <span id="payment-reference-help" class="mt-1 block text-xs font-normal text-slate-500">Se conserva como evidencia de la operación.</span>
                </label>
            </div>

            {{-- 4. Tipo de comprobante --}}
            <label class="min-w-0">Tipo de comprobante
                <select id="document-type" name="document_type" required>
                    @foreach($documentTypes as $authorization)
                        <option value="{{ $authorization->document_type }}" data-government="{{ in_array($authorization->document_type, ['B15','E45'], true) ? '1' : '0' }}" @selected($selectedDoc === $authorization->document_type)>
                            {{ $authorization->document_type }} · {{ $documentLabels[$authorization->document_type] ?? 'Comprobante fiscal' }} · {{ $authorization->remaining_count }} disponibles
                        </option>
                    @endforeach
                </select>
                <span class="mt-1 block text-xs font-normal text-slate-500">Para entidad pública use B15 o E45 con su RNC.</span>
            </label>

            {{-- 5. Datos fiscales y del cliente (se abre automáticamente cuando el comprobante o el monto lo exigen) --}}
            <details id="fiscal-client-details" class="rounded-2xl border border-slate-200 bg-white p-4" @if($openFiscalDetails) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-bold text-slate-800">
                    <span>Datos del cliente, RNC y envío de factura</span>
                    <span id="fiscal-client-badge" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">Opcional en E32</span>
                </summary>
                <div class="mt-4 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                    <label>Cliente
                        <input id="customer-name" name="customer_name" value="{{ old('customer_name', 'Consumidor final') }}" placeholder="Ej. Ministerio ABC o Consumidor final" maxlength="180">
                        <span id="customer-profile-status" class="mt-1 block text-xs font-normal text-slate-500">E32 menor a RD$ 250,000 no requiere identificación.</span>
                    </label>
                    <label>RNC o cédula
                        <input id="customer-tax-id" name="customer_tax_id" value="{{ old('customer_tax_id') }}" placeholder="RNC: 401-01006-2 · Cédula: 001-1234567-8" maxlength="30">
                        <span id="customer-tax-help" class="mt-1 block text-xs font-normal text-slate-500">Introduzca el RNC y salga del campo para consultar.</span>
                    </label>
                    <label class="sm:col-span-2">Correo del cliente (opcional)
                        <input id="customer-email" type="email" name="customer_email" value="{{ old('customer_email') }}" placeholder="cliente@empresa.com" maxlength="255">
                        <span class="mt-1 block text-xs font-normal text-slate-500">Si indica un correo, recibirá automáticamente la factura oficial en PDF.</span>
                    </label>
                    <label id="foreign-tax-field" class="hidden sm:col-span-2">Pasaporte / ID Extranjero
                        <input id="foreign-tax-id" name="foreign_tax_id" value="{{ old('foreign_tax_id') }}" placeholder="Ej. P98765432 (exportación o extranjero sin RNC)" maxlength="30">
                        <span class="mt-1 block text-xs font-normal text-slate-500">Úselo en E46 Exportaciones o para comprador extranjero en E32 ≥ RD$ 250,000.</span>
                    </label>
                </div>
            </details>

            {{-- 6. Cotización bajo demanda --}}
            @php($quoteStatuses = ['draft' => 'Borrador', 'issued' => 'Emitida', 'sent' => 'Enviada', 'approved' => 'Aprobada'])
            <details id="quote-details" class="rounded-2xl border border-slate-200 bg-white p-4" @if(filled(old('quote_id'))) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-bold text-slate-800">
                    <span>Aplicar cotización pendiente</span>
                    <span class="rounded-full {{ $approvedQuotes->isNotEmpty() ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-500' }} px-2.5 py-0.5 text-[11px] font-bold">
                        {{ $approvedQuotes->count() }} disponible(s)
                    </span>
                </summary>
                <div class="mt-3 border-t border-slate-100 pt-3">
                    <label>Cotización
                        <select id="sale-quote" name="quote_id">
                            <option value="">Venta directa, sin cotización</option>
                            @forelse($approvedQuotes as $quote)
                                @php($fuelLine = $quote->items->first())
                                <option
                                    value="{{ $quote->id }}"
                                    data-gallons="{{ $fuelLine->quantity }}"
                                    data-customer="{{ $quote->customer->legal_name ?? '' }}"
                                    data-tax="{{ $quote->customer->tax_id ?? '' }}"
                                    data-email="{{ $quote->customer->email ?? '' }}"
                                    data-profile="{{ $quote->customer?->taxProfile && $quote->customer->taxProfile->tax_status === 'ACTIVO' ? $quote->customer->taxProfile->id : '' }}"
                                    data-terms="{{ $quote->payment_terms }}"
                                    @selected(old('quote_id') == $quote->id)
                                >
                                    {{ $quote->number }} · {{ $quoteStatuses[$quote->status] ?? $quote->status }} · {{ $quote->customer->legal_name ?? 'Consumidor final' }} · {{ number_format((float) $fuelLine->quantity, 2) }} gal
                                </option>
                            @empty
                                <option value="" disabled>No hay cotizaciones pendientes de gas</option>
                            @endforelse
                        </select>
                        <span id="quote-note" class="mt-1 block text-xs font-normal text-slate-500">Al elegir una cotización, los galones se facturan con el precio vigente.</span>
                    </label>
                </div>
            </details>
        </div>

        <aside class="flex flex-col justify-between rounded-3xl bg-slate-950 p-5 text-white sm:p-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Resumen de cobro</p>
                <dl class="mt-5 space-y-3.5 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-400">Precio/galón</dt><dd class="font-bold">RD$ {{ number_format((float) $station->sale_price_per_gallon, 4) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-400">Galones</dt><dd id="summary-gallons" class="font-bold">0.0000</dd></div>
                    <div class="flex items-baseline justify-between border-t border-white/10 pt-4"><dt class="text-slate-300">Total</dt><dd id="summary-total" class="text-3xl font-black">RD$ 0.00</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-400">Cambio</dt><dd id="summary-change" class="font-bold text-emerald-400">RD$ 0.00</dd></div>
                </dl>
            </div>
            <div class="mt-6">
                <button id="sale-submit-button" type="submit" class="w-full min-h-12 rounded-xl bg-emerald-500 px-4 py-4 text-base font-black text-slate-950 transition hover:bg-emerald-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300 disabled:cursor-not-allowed disabled:opacity-60">
                    Facturar y confirmar venta
                </button>
                <p class="mt-3 text-center text-xs text-slate-400">Crea factura, cobro y salida de inventario en una sola transacción protegida.</p>
            </div>
        </aside>
    </form>
</section>
@endif

<section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-col gap-4 border-b border-slate-100 p-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h2 class="text-lg font-black">Ventas recientes</h2>
            <p class="text-sm text-slate-500">{{ $sales->total() }} {{ $sales->total() === 1 ? 'venta' : 'ventas' }} · 8 por página.</p>
        </div>
        <form method="get" class="grid w-full gap-2 sm:grid-cols-2 lg:w-auto lg:grid-cols-[14rem_9rem_9rem_9rem_auto]">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Venta, NCF o cliente" aria-label="Buscar venta, NCF o cliente" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <select name="status" aria-label="Estado de venta" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
                <option value="">Todos los estados</option>
                <option value="completed" @selected(request('status') === 'completed')>Completadas</option>
                <option value="voided" @selected(request('status') === 'voided')>Anuladas</option>
            </select>
            <input type="date" name="from" value="{{ request('from') }}" aria-label="Desde" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <input type="date" name="to" value="{{ request('to') }}" aria-label="Hasta" class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <div class="flex gap-2">
                <button class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Buscar</button>
                @if($hasSalesFilters)<a href="{{ route('sales.index') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-600">Limpiar</a>@endif
            </div>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm" data-responsive-table>
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Venta</th>
                    <th class="px-5 py-3">Cliente</th>
                    <th class="px-5 py-3">Total</th>
                    <th class="px-5 py-3">Estado</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sales as $sale)
                    <tr>
                        <td class="px-5 py-3" data-label="Venta">
                            <a class="font-bold text-slate-900 hover:text-blue-700" href="{{ route('sales.show', $sale) }}">{{ $sale->sale_number }}</a>
                            <span class="block text-xs text-slate-500">{{ $sale->sold_at->format('d/m/Y H:i') }} · {{ $sale->invoice?->ncf ?? 'Sin NCF' }} · {{ $sale->dispenser?->code ?? '—' }}</span>
                        </td>
                        <td class="px-5 py-3" data-label="Cliente">{{ $sale->customer_name ?: 'Consumidor final' }}</td>
                        <td class="px-5 py-3" data-label="Total">
                            <span class="font-bold">RD$ {{ number_format((float) $sale->total, 2) }}</span>
                            <span class="block text-xs text-slate-500">{{ $paymentLabels[$sale->payment_method] ?? $sale->payment_method }}</span>
                        </td>
                        <td class="px-5 py-3" data-label="Estado">
                            <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $sale->status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">{{ $sale->status === 'completed' ? 'Completada' : 'Anulada' }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td class="px-5 py-10 text-center text-sm text-slate-500" colspan="4">No hay ventas con ese criterio.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 px-5 py-4">
        <p class="text-xs text-slate-500">@if($sales->total() === 0)Sin resultados.@else Mostrando {{ $sales->firstItem() }}–{{ $sales->lastItem() }} de {{ $sales->total() }}.@endif</p>
        @if($sales->hasPages())<div class="mt-3">{{ $sales->links() }}</div>@endif
    </div>
</section>

@if($tankConfigured && $activeShift && $station->sale_price_per_gallon && $documentTypes->isNotEmpty())
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const form = document.querySelector('#sale-form');
    const submitBtn = document.querySelector('#sale-submit-button');
    const mode = document.querySelector('#quantity-mode'), price = Number(document.querySelector('#sale-price')?.value || 0);
    const amount = document.querySelector('#sale-amount'), gallons = document.querySelector('#sale-gallons'), payment = document.querySelector('#payment-method'), received = document.querySelector('#amount-received');
    const amountField = document.querySelector('#amount-field'), quickChips = document.querySelector('#quick-amount-chips'), gallonsField = document.querySelector('#gallons-field'), receivedField = document.querySelector('#received-field'), referenceField = document.querySelector('#payment-reference-field'), reference = document.querySelector('#payment-reference');
    const documentType = document.querySelector('#document-type'), customerTaxId = document.querySelector('#customer-tax-id'), customerName = document.querySelector('#customer-name'), customerEmail = document.querySelector('#customer-email'), customerProfileId = document.querySelector('#customer-tax-profile-id'), customerProfileStatus = document.querySelector('#customer-profile-status');
    const fiscalDetails = document.querySelector('#fiscal-client-details'), fiscalBadge = document.querySelector('#fiscal-client-badge');
    const quoteSelect = document.querySelector('#sale-quote'), quoteNote = document.querySelector('#quote-note');
    const selectedQuote = () => quoteSelect?.selectedOptions[0]?.value ? quoteSelect.selectedOptions[0] : null;
    let isSubmitting = false;

    const update = () => {
        const quote = selectedQuote();
        const quoteCredit = quote?.dataset.terms === 'credit';
        if (quote && mode.value !== 'gallons') mode.value = 'gallons';
        const byAmount = mode.value === 'amount';
        amountField.classList.toggle('hidden', !byAmount);
        quickChips?.classList.toggle('hidden', !byAmount);
        gallonsField.classList.toggle('hidden', byAmount);
        amount.required = byAmount; gallons.required = !byAmount; gallons.readOnly = Boolean(quote);
        const total = byAmount ? Number(amount.value || 0) : Number(gallons.value || 0) * price;
        const qty = byAmount && price > 0 ? total / price : Number(gallons.value || 0);
        const isCash = payment.value === 'cash' && !quoteCredit; const needsReference = !quoteCredit && ['transfer', 'cheque'].includes(payment.value);
        receivedField.classList.toggle('hidden', !isCash); received.required = isCash;
        referenceField.classList.toggle('hidden', !needsReference); reference.required = needsReference;
        if (needsReference) document.querySelector('#payment-reference-help').textContent = payment.value === 'cheque' ? 'Registre el código o número visible del cheque.' : 'Registre el código o número de la transferencia.';
        const requiresRncLookup = ['E31', 'B01', 'E44', 'B14', 'B15', 'E45'].includes(documentType.value);
        const isHighValueE32 = documentType.value === 'E32' && total >= 250000;
        const isExport = documentType.value === 'E46';
        const foreignField = document.querySelector('#foreign-tax-field');
        const foreignInput = document.querySelector('#foreign-tax-id');
        if (foreignField) foreignField.classList.toggle('hidden', !(isExport || isHighValueE32));
        customerTaxId.required = requiresRncLookup || (isHighValueE32 && !foreignInput?.value);
        customerName.required = requiresRncLookup || isExport || isHighValueE32;
        if (requiresRncLookup || isHighValueE32 || isExport) {
            if (fiscalDetails) fiscalDetails.open = true;
            if (fiscalBadge) {
                fiscalBadge.textContent = 'Requerido';
                fiscalBadge.className = 'rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800';
            }
        } else if (fiscalBadge) {
            fiscalBadge.textContent = 'Opcional en E32';
            fiscalBadge.className = 'rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600';
        }
        document.querySelector('#customer-tax-help').textContent = requiresRncLookup
            ? 'El RNC/cédula se verificará en línea antes de emitir.'
            : (isHighValueE32 ? 'E32 ≥ RD$ 250,000 exige identificar al comprador (RNC/Cédula o Pasaporte).' : 'E32 menor a RD$ 250,000 se emite a consumidor final (RFCE automático).');
        document.querySelector('#summary-gallons').textContent = qty.toFixed(4);
        document.querySelector('#summary-total').textContent = `RD$ ${total.toFixed(2)}`;
        document.querySelector('#summary-change').textContent = `RD$ ${Math.max(0, Number(received.value || 0) - total).toFixed(2)}`;
    };

    document.querySelectorAll('[data-quick-amount]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (mode.value !== 'amount') mode.value = 'amount';
            amount.value = Number(btn.dataset.quickAmount).toFixed(2);
            if (payment.value === 'cash' && (!received.value || Number(received.value) < Number(amount.value))) {
                received.value = amount.value;
            }
            update();
        });
    });

    [mode, amount, gallons, payment, received, reference, documentType, document.querySelector('#foreign-tax-id')].forEach(el => { el?.addEventListener('input', update); el?.addEventListener('change', update); });

    let lookupTimer;
    let lookupSeq = 0;
    const lookupRnc = async () => {
        const normalized = customerTaxId.value.replace(/\D/g, '');
        if (!['E31', 'B01', 'E44', 'B14', 'B15', 'E45'].includes(documentType.value) || ![9, 11].includes(normalized.length)) return;
        lookupSeq += 1;
        const seq = lookupSeq;
        customerProfileStatus.textContent = 'Consultando RNC…'; customerProfileStatus.className = 'mt-1 block text-xs font-normal text-blue-700';
        try {
            const response = await fetch(`{{ route('sales.customer-rnc') }}?customer_tax_id=${encodeURIComponent(normalized)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const result = await response.json();
            if (seq !== lookupSeq) return;
            if (!response.ok) throw new Error(result.message || 'No fue posible verificar el RNC.');
            customerTaxId.value = result.tax_id;
            customerName.value = result.legal_name;
            customerName.readOnly = true;
            customerProfileId.value = result.id;
            if (customerEmail && result.customer_email && !customerEmail.value.trim()) {
                customerEmail.value = result.customer_email;
            }
            customerProfileStatus.textContent = `RNC verificado · ${result.tax_status || 'Estado consultado'}`;
            customerProfileStatus.className = 'mt-1 block text-xs font-normal text-emerald-700';
        } catch (error) {
            if (seq !== lookupSeq) return;
            customerProfileId.value = '';
            customerName.readOnly = false;
            customerProfileStatus.textContent = error.message || 'No fue posible verificar el RNC.';
            customerProfileStatus.className = 'mt-1 block text-xs font-normal text-red-700';
        }
    };

    const applyQuote = () => {
        const quote = selectedQuote();
        if (!quote) {
            gallons.readOnly = false;
            customerTaxId.readOnly = false;
            if (quoteNote) quoteNote.textContent = 'Al elegir una cotización, los galones se facturan con el precio vigente y se descuentan del inventario una sola vez.';
            update();
            return;
        }
        mode.value = 'gallons';
        gallons.value = quote.dataset.gallons || '';
        if (quote.dataset.customer) customerName.value = quote.dataset.customer;
        customerTaxId.value = quote.dataset.tax || '';
        if (customerEmail && quote.dataset.email) customerEmail.value = quote.dataset.email;
        customerProfileId.value = quote.dataset.profile || '';
        customerName.readOnly = Boolean(quote.dataset.profile);
        customerTaxId.readOnly = Boolean(quote.dataset.tax);
        if (fiscalDetails && (quote.dataset.customer || quote.dataset.tax)) fiscalDetails.open = true;
        if (quoteNote) quoteNote.textContent = quote.dataset.terms === 'credit'
            ? 'Cotización a crédito: la factura abre la cuenta por cobrar. Los galones salen de la cotización.'
            : 'Los galones salen de la cotización. Elija la manguera, el comprobante y la forma de pago.';
        update();
    };

    quoteSelect?.addEventListener('change', applyQuote);
    customerTaxId?.addEventListener('blur', lookupRnc);
    customerTaxId?.addEventListener('input', () => { customerProfileId.value = ''; customerName.readOnly = false; clearTimeout(lookupTimer); lookupTimer = setTimeout(lookupRnc, 700); });
    documentType?.addEventListener('change', () => { if (selectedQuote()) { update(); return; } customerProfileId.value = ''; customerName.readOnly = false; update(); if (documentType.value === 'E32') { customerName.value = 'Consumidor final'; customerTaxId.value = ''; if (customerEmail) customerEmail.value = ''; } });

    form?.addEventListener('submit', (event) => {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }
        if (!form.checkValidity()) {
            return;
        }
        isSubmitting = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');
            submitBtn.textContent = 'Facturando venta…';
        }
    });

    applyQuote();
})();
</script>
@endif
@endsection
