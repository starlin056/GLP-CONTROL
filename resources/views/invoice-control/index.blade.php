@extends('layouts.app')
@section('title','Control de facturas · GLP Control')
@section('heading','Control de facturas')
@section('content')
<div class="mb-7 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
    <div>
        <p class="text-xs font-bold uppercase tracking-widest text-red-700">Autorizaciones, e-CF Administrativos y ANECF</p>
        <h1 class="mt-1 text-3xl font-black text-slate-900">Control de facturas</h1>
        <p class="mt-2 text-sm text-slate-500">{{ $isAdministrator ? 'Autorice reversiones de turno, emita Notas de Crédito/Débito (E34/E33), Compras/Gastos/Exterior (E41/E43/E47) y anule secuencias vírgenes (ANECF).' : 'Consulte el estado de las solicitudes de anulación que ha enviado.' }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if(auth()->user()->can('reports.view') || auth()->user()->can('invoice_control.authorize') || auth()->user()->can('company.fiscal_manage'))
            <a href="{{ route('invoice-exports.index') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-3 text-center text-sm font-bold text-white shadow-sm transition hover:bg-blue-700">
                <x-icon name="download" class="h-4 w-4"/>
                <span>Exportar facturas (ZIP / PDF / Excel)</span>
            </a>
        @endif
        <a href="{{ route('sales.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-center text-sm font-bold text-slate-700 shadow-sm hover:bg-slate-50">Ir al punto de venta →</a>
    </div>
</div>

@if(session('status'))<div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><p class="font-bold">No se pudo completar la operación:</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <article class="rounded-2xl border border-amber-200 bg-amber-50 p-5"><p class="text-xs font-bold uppercase text-amber-700">Pendientes</p><p class="mt-2 text-3xl font-black text-amber-950">{{ $stats['pending'] }}</p><p class="text-xs text-amber-800">Requieren decisión</p></article>
    <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5"><p class="text-xs font-bold uppercase text-emerald-700">Aprobadas</p><p class="mt-2 text-3xl font-black text-emerald-950">{{ $stats['approved'] }}</p><p class="text-xs text-emerald-800">Reversiones ejecutadas</p></article>
    <article class="rounded-2xl border border-red-200 bg-red-50 p-5"><p class="text-xs font-bold uppercase text-red-700">Rechazadas</p><p class="mt-2 text-3xl font-black text-red-950">{{ $stats['rejected'] }}</p><p class="text-xs text-red-800">Facturas conservadas</p></article>
</div>

@php
    $activeControlTab = old('_tab', request('tab', isset($selectedRefInvoice) ? 'admin-ecf' : 'voids'));
    if (! in_array($activeControlTab, ['voids', 'admin-ecf', 'anecf'], true)) {
        if ($errors->hasAny(['sequence_from', 'sequence_to', 'reason'])) {
            $activeControlTab = 'anecf';
        } elseif ($errors->hasAny(['document_type', 'referenced_ncf', 'unit_price', 'description', 'foreign_tax_id'])) {
            $activeControlTab = 'admin-ecf';
        } else {
            $activeControlTab = 'voids';
        }
    }
@endphp

@if($isAdministrator)
    <div class="mb-5 flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm" role="tablist" aria-label="Tareas de control de facturas">
        <button type="button" role="tab" data-control-tab="voids" aria-controls="control-panel-voids" aria-selected="{{ $activeControlTab === 'voids' ? 'true' : 'false' }}" class="control-tab inline-flex min-h-10 items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition {{ $activeControlTab === 'voids' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
            <span>Anulaciones de turno</span>
            @if(($stats['pending'] ?? 0) > 0)
                <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-black text-slate-950">{{ $stats['pending'] }}</span>
            @endif
        </button>
        <button type="button" role="tab" data-control-tab="admin-ecf" aria-controls="control-panel-admin-ecf" aria-selected="{{ $activeControlTab === 'admin-ecf' ? 'true' : 'false' }}" class="control-tab inline-flex min-h-10 items-center rounded-xl px-4 py-2 text-sm font-bold transition {{ $activeControlTab === 'admin-ecf' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
            Emitir e-CF administrativo
        </button>
        <button type="button" role="tab" data-control-tab="anecf" aria-controls="control-panel-anecf" aria-selected="{{ $activeControlTab === 'anecf' ? 'true' : 'false' }}" class="control-tab inline-flex min-h-10 items-center rounded-xl px-4 py-2 text-sm font-bold transition {{ $activeControlTab === 'anecf' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
            Anular secuencias (ANECF)
        </button>
    </div>
@endif

<section id="control-panel-voids" role="tabpanel" data-control-panel="voids" class="{{ $isAdministrator && $activeControlTab !== 'voids' ? 'hidden' : '' }} overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 bg-slate-50 p-6">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-xl font-black">{{ $isAdministrator ? 'Solicitudes de anulación por revisar' : 'Mis solicitudes de anulación' }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $isAdministrator ? 'Solo propietario y administrador pueden ejecutar la reversión operativa de inventario y caja.' : 'La factura permanece válida mientras la solicitud esté pendiente.' }}</p>
            </div>
            <span class="w-fit rounded-full bg-white px-3 py-1 text-xs font-bold text-slate-700 shadow-sm">{{ $stats['pending'] }} pendientes</span>
        </div>
    </div>
    <div class="divide-y divide-slate-100">
    @forelse($voidRequests as $authorization)
        @php($statusStyle = ['pending'=>'bg-amber-50 text-amber-700','approved'=>'bg-emerald-50 text-emerald-700','rejected'=>'bg-red-50 text-red-700'][$authorization->status] ?? 'bg-slate-100 text-slate-700')
        @php($statusLabel = ['pending'=>'Pendiente','approved'=>'Aprobada','rejected'=>'Rechazada'][$authorization->status] ?? $authorization->status)
        <article class="p-6">
            <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('sales.show',$authorization->sale) }}" class="text-lg font-black text-blue-700">{{ $authorization->sale->sale_number }}</a>
                        <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $statusStyle }}">{{ $statusLabel }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">NCF {{ $authorization->sale->invoice?->ncf }} · RD$ {{ number_format((float)$authorization->sale->total,2) }} · {{ number_format((float)$authorization->sale->gallons,4) }} gal · {{ $authorization->sale->dispenser?->code }}</p>
                    <p class="mt-3 text-sm"><b>Solicita:</b> {{ $authorization->requester->name }} · {{ $authorization->requested_at->format('d/m/Y H:i') }}</p>
                    <p class="mt-1 text-sm text-slate-700"><b>Motivo:</b> {{ $authorization->reason }}</p>
                    @if($authorization->reviewer)<p class="mt-2 text-xs text-slate-500">Revisó {{ $authorization->reviewer->name }} el {{ $authorization->reviewed_at?->format('d/m/Y H:i') }} · {{ $authorization->review_notes }}</p>@endif
                </div>
                <a href="{{ route('sales.show',$authorization->sale) }}" class="w-fit rounded-xl border border-blue-200 bg-blue-50 px-4 py-2 text-xs font-black text-blue-700">Ver factura</a>
            </div>
            @if($isAdministrator && $authorization->status==='pending')
            <div class="mt-5 grid gap-4 lg:grid-cols-2">
                <form method="post" action="{{ route('invoice-control.void-authorizations.approve',$authorization) }}" class="space-y-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-5" autocomplete="off">@csrf<input type="hidden" name="_tab" value="voids"><h3 class="font-black text-emerald-950">Aprobar y ejecutar</h3><p class="text-xs text-emerald-800">Revierte inventario y caja sin borrar la factura ni su historial.</p><label>Nota de aprobación<input name="review_notes" placeholder="Ej. Factura duplicada verificada"></label><label>Contraseña administrativa<input name="admin_password" type="password" placeholder="Confirma tu contraseña" autocomplete="new-password" required></label><button class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-bold text-white">Autorizar anulación</button></form>
                <form method="post" action="{{ route('invoice-control.void-authorizations.reject',$authorization) }}" class="space-y-4 rounded-2xl border border-red-200 bg-red-50 p-5" autocomplete="off">@csrf<input type="hidden" name="_tab" value="voids"><h3 class="font-black text-red-950">Rechazar solicitud</h3><p class="text-xs text-red-800">La venta, el inventario y el cobro permanecen vigentes.</p><label>Motivo del rechazo<input name="review_notes" minlength="5" maxlength="255" placeholder="Ej. La venta fue validada como correcta" required></label><label>Contraseña administrativa<input name="admin_password" type="password" placeholder="Confirma tu contraseña" autocomplete="new-password" required></label><button class="w-full rounded-xl bg-red-700 px-4 py-3 font-bold text-white">Rechazar y registrar</button></form>
            </div>
            @endif
        </article>
    @empty
        <div class="p-12 text-center"><div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-slate-100 text-slate-500"><x-icon name="invoice-control" class="h-7 w-7"/></div><p class="mt-4 text-lg font-black text-slate-700">No hay solicitudes registradas</p><p class="mt-1 text-sm text-slate-500">Las solicitudes aparecerán aquí con su factura, motivo y responsable.</p></div>
    @endforelse
    </div>
</section>

@if($isAdministrator)
@php($adminDocLabels = ['E34' => 'E34 · Nota de Crédito Electrónica', 'E33' => 'E33 · Nota de Débito Electrónica', 'E41' => 'E41 · Compras (Proveedor Informal)', 'E43' => 'E43 · Gastos Menores', 'E47' => 'E47 · Pagos al Exterior', 'B04' => 'B04 · Nota de Crédito (Contingencia Serie B)'])
<div id="control-panel-admin-ecf" role="tabpanel" data-control-panel="admin-ecf" class="{{ $activeControlTab !== 'admin-ecf' ? 'hidden' : '' }} space-y-6">
    {{-- Emisión de e-CF Administrativos --}}
    <section class="overflow-hidden rounded-3xl border border-blue-200 bg-white shadow-sm">
        <div class="border-b border-blue-100 bg-blue-50 p-6">
            <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Norma General DGII 01-2020</p>
            <h2 class="mt-1 text-xl font-black text-slate-900">Emitir e-CF Administrativo (E33, E34, E41, E43, E47)</h2>
            <p class="mt-1 text-xs text-slate-600">Para reversar fiscalmente un e-CF ya transmitido a DGII utilice <b>E34 Nota de Crédito</b>. Cada emisión se firma y envía individualmente.</p>
        </div>

        @if(($adminAuthorizations ?? collect())->isEmpty())
            <div class="p-6 text-sm text-amber-900 bg-amber-50/70">
                No tiene secuencias activas para <b>E33, E34, E41, E43 o E47</b>. Regístrelas primero en <a href="{{ route('company.index') }}" class="font-bold underline">Empresa → Comprobantes fiscales</a>.
            </div>
        @else
            <form id="admin-ecf-form" method="post" action="{{ route('invoice-control.ecf.store') }}" class="space-y-4 p-6" autocomplete="off">
                @csrf
                <input type="hidden" name="_tab" value="admin-ecf">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-xs font-bold text-slate-700 sm:col-span-2">
                        Tipo de comprobante administrativo
                        <select id="admin-doc-type" name="document_type" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold">
                            @foreach($adminAuthorizations as $authRow)
                                <option value="{{ $authRow->document_type }}" @selected(old('document_type', isset($selectedRefInvoice) ? 'E34' : '') === $authRow->document_type)>
                                    {{ $adminDocLabels[$authRow->document_type] ?? $authRow->document_type }} ({{ $authRow->remaining_count }} disponibles)
                                </option>
                            @endforeach
                        </select>
                    </label>
                </div>

                {{-- Bloque para E33 / E34 / B04 --}}
                <div id="admin-mod-fields" class="space-y-3 rounded-2xl border border-blue-100 bg-blue-50/50 p-4">
                    <p class="text-xs font-black uppercase text-blue-900">Referencia del Comprobante Modificado (E33 / E34)</p>
                    <label class="block text-xs font-bold text-slate-700">
                        Seleccionar factura reciente
                        <select id="admin-ref-invoice" name="referenced_invoice_id" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold">
                            <option value="">— Seleccionar o escribir e-NCF abajo —</option>
                            @foreach($recentInvoicesForReference ?? [] as $inv)
                                <option value="{{ $inv->id }}"
                                    data-ncf="{{ $inv->ncf }}"
                                    data-customer="{{ $inv->customer_name }}"
                                    data-taxid="{{ $inv->customer_tax_id }}"
                                    data-subtotal="{{ $inv->subtotal }}"
                                    @selected((int) old('referenced_invoice_id', $selectedRefInvoice?->id ?? 0) === (int) $inv->id)>
                                    {{ $inv->ncf }} · {{ $inv->customer_name }} · RD$ {{ number_format((float) $inv->total, 2) }} ({{ $inv->issued_at->format('d/m/Y') }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-bold text-slate-700">
                            O escribir NCF/e-NCF original
                            <input id="admin-ref-ncf" name="referenced_ncf" value="{{ old('referenced_ncf', $selectedRefInvoice?->ncf) }}" placeholder="Ej. E310000000001" maxlength="19" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                        </label>
                        <label class="block text-xs font-bold text-slate-700">
                            Código de modificación DGII
                            <select name="modification_code" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold">
                                <option value="1" @selected(old('modification_code', '1') == '1')>1 · Anula el NCF modificado</option>
                                <option value="2" @selected(old('modification_code') == '2')>2 · Corrige texto del comprobante</option>
                                <option value="3" @selected(old('modification_code') == '3')>3 · Corrige montos del NCF</option>
                                <option value="4" @selected(old('modification_code') == '4')>4 · Reemplazo contingencia</option>
                            </select>
                        </label>
                    </div>
                    <label class="block text-xs font-bold text-slate-700">
                        Razón de modificación
                        <input name="modification_reason" value="{{ old('modification_reason') }}" placeholder="Ej. Anulación total o ajuste de precio acordado" maxlength="255" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-xs font-bold text-slate-700">
                        Cliente / Proveedor / Beneficiario
                        <input id="admin-customer-name" name="customer_name" value="{{ old('customer_name', $selectedRefInvoice?->customer_name) }}" placeholder="Razón social o nombre" maxlength="180" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                    <label id="admin-rnc-wrap" class="block text-xs font-bold text-slate-700">
                        RNC o Cédula (E33, E34, E41)
                        <input id="admin-customer-tax" name="customer_tax_id" value="{{ old('customer_tax_id', $selectedRefInvoice?->customer_tax_id) }}" placeholder="9 u 11 dígitos" maxlength="30" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                    <label id="admin-foreign-wrap" class="hidden block text-xs font-bold text-slate-700 sm:col-span-2">
                        Identificador Tributario Extranjero (Obligatorio en E47)
                        <input name="foreign_tax_id" value="{{ old('foreign_tax_id') }}" placeholder="Ej. US-998877665" maxlength="30" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <label class="block text-xs font-bold text-slate-700 sm:col-span-2">
                        Descripción del ítem / concepto
                        <input name="description" value="{{ old('description', isset($selectedRefInvoice) ? 'Reversión / ajuste comprobante '.$selectedRefInvoice->ncf : '') }}" required maxlength="255" placeholder="Ej. Ajuste GLP / Servicio técnico" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        Bien / Servicio
                        <select name="indicador_bien_servicio" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold">
                            <option value="1">1 · Bien</option>
                            <option value="2">2 · Servicio</option>
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        Tasa ITBIS
                        <select id="admin-tax-rate" name="tax_rate" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold">
                            <option value="0">0% (Exento / GLP)</option>
                            <option value="18">18% ITBIS</option>
                            <option value="16">16% ITBIS</option>
                        </select>
                    </label>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-xs font-bold text-slate-700">
                        Cantidad
                        <input type="number" name="quantity" value="{{ old('quantity', '1') }}" min="0.0001" step="0.0001" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        Precio Unitario (sin ITBIS) RD$
                        <input id="admin-unit-price" type="number" name="unit_price" value="{{ old('unit_price', $selectedRefInvoice?->subtotal) }}" min="0.01" step="0.01" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                </div>

                {{-- Retenciones E41 / E47 --}}
                <div id="admin-retentions-wrap" class="hidden grid gap-3 rounded-2xl border border-amber-200 bg-amber-50/60 p-4 sm:grid-cols-3">
                    <label class="block text-xs font-bold text-amber-950">
                        ITBIS Retenido RD$
                        <input type="number" name="itbis_withheld" value="{{ old('itbis_withheld', '0.00') }}" min="0" step="0.01" class="mt-1 w-full rounded-xl border border-amber-300 bg-white p-2 text-xs">
                    </label>
                    <label class="block text-xs font-bold text-amber-950">
                        ISR Retenido RD$
                        <input type="number" name="isr_withheld" value="{{ old('isr_withheld', '0.00') }}" min="0" step="0.01" class="mt-1 w-full rounded-xl border border-amber-300 bg-white p-2 text-xs">
                    </label>
                    <label class="block text-xs font-bold text-amber-950">
                        Tipo Retención ISR
                        <select name="isr_retention_type" class="mt-1 w-full rounded-xl border border-amber-300 bg-white p-2 text-xs">
                            <option value="2">2 · Honorarios / Servicios</option>
                            <option value="1">1 · Alquileres</option>
                            <option value="5">5 · Dividendos / Intereses Ext.</option>
                            <option value="8">8 · Otras rentas</option>
                        </select>
                    </label>
                </div>

                <label class="block text-xs font-bold text-slate-700">
                    Contraseña administrativa para firmar y emitir
                    <input type="password" name="admin_password" required autocomplete="new-password" placeholder="Confirme su contraseña" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs">
                </label>

                <button class="w-full rounded-xl bg-blue-600 px-5 py-3 text-sm font-black text-white hover:bg-blue-700">
                    Emitir y Transmitir e-CF
                </button>
            </form>
        @endif
    </section>

    {{-- Historial de e-CF Administrativos Emitidos --}}
    @if(($recentAdminInvoices ?? collect())->isNotEmpty())
    <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 bg-slate-50 p-5">
            <h2 class="text-lg font-black text-slate-900">Comprobantes Administrativos Emitidos (E33, E34, E41, E43, E47)</h2>
        </div>
        <div class="table-scroll table-scroll-sticky">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">e-NCF / Tipo</th>
                        <th class="px-5 py-3">Contraparte</th>
                        <th class="px-5 py-3">Referencia</th>
                        <th class="px-5 py-3 text-right">Total</th>
                        <th class="px-5 py-3">Estado DGII</th>
                        <th class="px-5 py-3 text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($recentAdminInvoices as $admInv)
                        <tr>
                            <td class="px-5 py-3">
                                <b>{{ $admInv->ncf }}</b>
                                <span class="block text-xs text-slate-500">{{ $admInv->document_type }} · {{ $admInv->issued_at->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="px-5 py-3">{{ $admInv->customer_name }}</td>
                            <td class="px-5 py-3 text-xs text-slate-600">{{ $admInv->referencedInvoice?->ncf ?? '—' }}</td>
                            <td class="px-5 py-3 text-right font-bold">RD$ {{ number_format((float) $admInv->total, 2) }}</td>
                            <td class="px-5 py-3">
                                @php($st = $admInv->ecfDocument?->status ?? 'local')
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ in_array($st, ['accepted', 'received', 'accepted_conditional'], true) ? 'bg-emerald-50 text-emerald-700' : (in_array($st, ['rejected', 'error'], true) ? 'bg-red-50 text-red-700' : 'bg-blue-50 text-blue-700') }}">
                                    {{ $admInv->ecfDocument?->mseller_status ?: strtoupper($st) }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('invoices.print', $admInv) }}" class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-800 hover:bg-slate-50">Imprimir RI</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>

{{-- Anulación de Secuencias Vírgenes ANECF --}}
<section id="control-panel-anecf" role="tabpanel" data-control-panel="anecf" class="{{ $activeControlTab !== 'anecf' ? 'hidden' : '' }} overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm flex flex-col justify-between">
    <div>
        <div class="border-b border-slate-100 bg-amber-50 p-6">
            <p class="text-xs font-bold uppercase tracking-widest text-amber-800">Formato Oficial ANECF DGII</p>
            <h2 class="mt-1 text-xl font-black text-slate-900">Anular Secuencias No Utilizadas (ANECF)</h2>
            <p class="mt-1 text-xs text-amber-900">Úselo <b>exclusivamente</b> para rangos de e-NCF que nunca fueron emitidos (por vencimiento o baja de serie). Si el e-CF ya se emitió, el sistema bloqueará ANECF y deberá usar <b>E34</b>.</p>
        </div>

        <form method="post" action="{{ route('invoice-control.ecf.void-sequences') }}" class="space-y-4 p-6" autocomplete="off">
            @csrf
            <input type="hidden" name="_tab" value="anecf">
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="block text-xs font-bold text-slate-700">
                    Tipo e-CF
                    <select name="document_type" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs font-semibold">
                        @foreach(\App\Models\Invoice::DGII_ECF_TYPES as $code => $label)
                            @if(str_starts_with($code, 'E'))
                                <option value="{{ $code }}" @selected(old('document_type') === $code)>{{ $code }} · {{ $label }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    Secuencia Desde
                    <input type="number" name="sequence_from" value="{{ old('sequence_from') }}" min="1" required placeholder="Ej. 51" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs">
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    Secuencia Hasta
                    <input type="number" name="sequence_to" value="{{ old('sequence_to') }}" min="1" required placeholder="Ej. 100" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs">
                </label>
            </div>

            <label class="block text-xs font-bold text-slate-700">
                Motivo de anulación de secuencias vírgenes
                <input name="reason" value="{{ old('reason') }}" minlength="8" maxlength="255" required placeholder="Ej. Vencimiento de autorización DGII sin uso" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs">
            </label>

            <label class="block text-xs font-bold text-slate-700">
                Contraseña administrativa
                <input type="password" name="admin_password" required autocomplete="new-password" placeholder="Confirme su contraseña" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs">
            </label>

            <button class="w-full rounded-xl bg-slate-900 px-5 py-3 text-sm font-black text-white hover:bg-slate-800">
                Transmitir Anulación ANECF a DGII
            </button>
        </form>
    </div>

    @if(($recentSequenceVoids ?? collect())->isNotEmpty())
        <div class="border-t border-slate-100 p-6">
            <h3 class="text-xs font-black uppercase tracking-wider text-slate-500">Últimas anulaciones ANECF enviadas</h3>
            <ul class="mt-3 space-y-2 text-xs">
                @foreach($recentSequenceVoids as $voidItem)
                    @php($firstRange = is_array($voidItem->ranges) ? ($voidItem->ranges[0] ?? []) : [])
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2">
                        <span><b>{{ $firstRange['secuenciaDesde'] ?? '—' }} – {{ $firstRange['secuenciaHasta'] ?? '—' }}</b> ({{ $voidItem->total_voided }} sec.) · {{ $voidItem->reason }}</span>
                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-bold text-emerald-800">{{ strtoupper($voidItem->status) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</section>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const controlTabs = document.querySelectorAll('[data-control-tab]');
    const controlPanels = document.querySelectorAll('[data-control-panel]');
    const activateControlTab = (key) => {
        controlPanels.forEach((panel) => panel.classList.toggle('hidden', panel.dataset.controlPanel !== key));
        controlTabs.forEach((btn) => {
            const active = btn.dataset.controlTab === key;
            btn.setAttribute('aria-selected', String(active));
            btn.classList.toggle('bg-slate-900', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('text-slate-600', !active);
            btn.classList.toggle('hover:bg-slate-100', !active);
        });
    };
    controlTabs.forEach((btn) => btn.addEventListener('click', () => {
        const key = btn.dataset.controlTab;
        if (!key) return;
        activateControlTab(key);
        try { history.replaceState(null, '', '#tab-' + key); } catch (_) {}
    }));
    if (window.location.hash.startsWith('#tab-')) {
        const hashKey = window.location.hash.slice(5);
        if (Array.from(controlTabs).some((b) => b.dataset.controlTab === hashKey)) {
            activateControlTab(hashKey);
        }
    }

    const docType = document.getElementById('admin-doc-type');
    const modFields = document.getElementById('admin-mod-fields');
    const retentionsWrap = document.getElementById('admin-retentions-wrap');
    const foreignWrap = document.getElementById('admin-foreign-wrap');
    const rncWrap = document.getElementById('admin-rnc-wrap');
    const refSelect = document.getElementById('admin-ref-invoice');
    const refNcf = document.getElementById('admin-ref-ncf');
    const custName = document.getElementById('admin-customer-name');
    const custTax = document.getElementById('admin-customer-tax');
    const unitPrice = document.getElementById('admin-unit-price');
    const taxRate = document.getElementById('admin-tax-rate');

    const syncAdminFields = () => {
        if (!docType) return;
        const val = docType.value;
        const isNote = ['E33', 'E34', 'B04'].includes(val);
        const hasRetentions = ['E41', 'E47'].includes(val);
        const isForeign = val === 'E47';
        if (modFields) modFields.classList.toggle('hidden', !isNote);
        if (retentionsWrap) retentionsWrap.classList.toggle('hidden', !hasRetentions);
        if (foreignWrap) foreignWrap.classList.toggle('hidden', !isForeign);
        if (rncWrap) rncWrap.classList.toggle('hidden', val === 'E43' || isForeign);
        if (['E43', 'E47'].includes(val) && taxRate) {
            taxRate.value = '0';
        }
    };

    docType?.addEventListener('change', syncAdminFields);
    refSelect?.addEventListener('change', () => {
        const opt = refSelect.selectedOptions[0];
        if (!opt || !opt.value) return;
        if (refNcf) refNcf.value = opt.dataset.ncf || '';
        if (custName && opt.dataset.customer) custName.value = opt.dataset.customer;
        if (custTax && opt.dataset.taxid) custTax.value = opt.dataset.taxid;
        if (unitPrice && opt.dataset.subtotal) unitPrice.value = opt.dataset.subtotal;
    });

    syncAdminFields();
})();
</script>
@endif
@endsection
