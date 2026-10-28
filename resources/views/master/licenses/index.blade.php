@extends('layouts.master')
@section('title', 'Licencias · Master')
@section('heading', 'Gestión Global de Licencias')

@section('content')
<div class="space-y-6">
    {{-- Formulario colapsable para crear nueva licencia --}}
    <details class="rounded-3xl border border-blue-200 bg-white shadow-sm overflow-hidden" {{ $errors->any() ? 'open' : '' }}>
        <summary class="cursor-pointer p-5 font-black text-blue-700 hover:bg-blue-50/50 flex items-center justify-between transition">
            <span class="flex items-center gap-2">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700 text-sm font-black">+</span>
                <span>Crear o Asignar Nueva Licencia</span>
            </span>
            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Haga clic para desplegar</span>
        </summary>
        <form method="post" action="{{ route('master.licenses.store') }}" data-license-term class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-3 bg-slate-50/30">
            @csrf
            <label class="block md:col-span-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Tipo de licencia</span>
                <select name="commercial_plan_id" data-term-plan class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    <option value="">Sin plan del catálogo</option>
                    @foreach($plans as $plan)
                        <option value="{{ $plan->id }}" data-monthly-days="{{ $plan->monthlyDays() }}" data-users="{{ $plan->max_users }}" data-fiscal="{{ $plan->max_fiscal_invoices }}" data-extra="{{ $plan->extra_fiscal_invoice_price }}">{{ $plan->name }} · RD$ {{ number_format((float) $plan->price, 2) }}/mes · RD$ {{ number_format($plan->listedAnnualPrice(), 2) }}/año</option>
                    @endforeach
                </select>
                <span class="mt-1 block text-[11px] text-slate-500">Un plan de 30 días activa un mes. El cobro anual activa 365 días.</span>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Cobro</span>
                <select name="billing_cycle" data-term-cycle class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    <option value="monthly" selected>Mensual</option>
                    <option value="annual">Anual</option>
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Empresa</span>
                <select name="company_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->trade_name ?: $company->legal_name }} (RNC: {{ $company->tax_id ?: 'S/D' }})</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre de Licencia</span>
                <input name="name" data-term-name value="Licencia comercial mensual" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Límite de Usuarios (Asientos)</span>
                <input type="number" min="1" name="max_users" data-term-users value="5" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Fecha de Inicio</span>
                <input type="datetime-local" name="starts_at" data-term-start value="{{ now()->format('Y-m-d\TH:i') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Fecha de Vencimiento</span>
                <input type="datetime-local" name="ends_at" data-term-end value="{{ now()->addDays(30)->format('Y-m-d\TH:i') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Estado Inicial</span>
                <select name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    <option value="active">Activa</option>
                    <option value="scheduled">Programada</option>
                    <option value="suspended">Suspendida</option>
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Comprobantes e-CF incluidos</span>
                <input type="number" min="0" name="max_fiscal_invoices" data-term-fiscal value="150" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900" title="Cupo de comprobantes fiscales incluidos en el período">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Tope máximo duro e-CF</span>
                <input type="number" min="0" name="hard_max_fiscal_invoices" placeholder="Ej. 500 (techo proveedor)" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900" title="Bloquea la emisión al alcanzar este límite incluso con recargo activo">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Precio RD$ / extra</span>
                <input type="number" min="0" step="0.01" name="extra_fiscal_invoice_price" data-term-extra value="1.00" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900" title="Costo por cada comprobante adicional al superar el cupo">
            </label>
            <div class="flex items-center gap-6 pt-5 md:col-span-3">
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-bold text-slate-700">
                    <input type="checkbox" name="allow_overage" value="1" checked class="rounded border-slate-300 text-blue-600">
                    <span>Permitir comprobantes extras (con recargo acumulado para renovación)</span>
                </label>
            </div>
            <label class="block md:col-span-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Notas u Observaciones</span>
                <textarea name="notes" rows="2" placeholder="Términos de contratación, acuerdo comercial o referencia de pago..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900"></textarea>
            </label>
            <div class="md:col-span-3">
                <button class="rounded-xl bg-blue-600 px-6 py-3 text-sm font-bold text-white hover:bg-blue-700 transition shadow-xs">
                    Guardar y Activar Licencia
                </button>
            </div>
        </form>
    </details>

    {{-- Barra de herramientas: Filtros rápidos por estado y buscador en vivo --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs">
        {{-- Pestañas de estado con conteos (envoltura limpia sin scrollbar forzado) --}}
        <nav class="flex flex-wrap items-center gap-2">
            @php
                $tabConfig = [
                    'all' => ['label' => 'Todas', 'count' => $stats['total']],
                    'expiring_soon' => ['label' => 'Por vencer (≤30d)', 'count' => $stats['expiring_soon'], 'alert' => true],
                    'active' => ['label' => 'Activas', 'count' => $stats['active']],
                    'expired' => ['label' => 'Vencidas', 'count' => $stats['expired']],
                    'suspended' => ['label' => 'Suspendidas', 'count' => $stats['suspended']],
                ];
            @endphp
            @foreach($tabConfig as $key => $tab)
                <a href="{{ route('master.licenses.index', ['status' => $key, 'search' => $search]) }}"
                   class="inline-flex items-center rounded-xl px-3.5 py-2 text-xs font-bold transition whitespace-nowrap shadow-2xs {{ $currentStatus === $key ? 'bg-blue-600 text-white' : 'bg-slate-50 border border-slate-200 text-slate-700 hover:bg-slate-100' }}">
                    <span>{{ $tab['label'] }}</span>
                    <span class="ml-1.5 rounded-full px-2 py-0.5 text-[10px] font-extrabold {{ $currentStatus === $key ? 'bg-blue-800 text-white' : (isset($tab['alert']) && $tab['count'] > 0 ? 'bg-amber-100 text-amber-800 font-black' : 'bg-slate-200 text-slate-700') }}">
                        {{ $tab['count'] }}
                    </span>
                </a>
            @endforeach
        </nav>

        {{-- Buscador rápido --}}
        <form method="get" action="{{ route('master.licenses.index') }}" class="relative w-full lg:w-80 shrink-0">
            <input type="hidden" name="status" value="{{ $currentStatus }}">
            <input 
                type="search" 
                name="search" 
                value="{{ $search }}" 
                placeholder="Buscar empresa, RNC o licencia..."
                class="w-full rounded-xl border border-slate-300 bg-slate-50/50 py-2.5 pl-9 pr-8 text-xs font-semibold text-slate-900 placeholder-slate-400 shadow-2xs focus:border-blue-500 focus:bg-white focus:outline-none"
            >
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">🔍</span>
            @if($search)
                <a href="{{ route('master.licenses.index', ['status' => $currentStatus]) }}" class="absolute inset-y-0 right-0 flex items-center pr-3 text-xs text-slate-400 hover:text-slate-600">✕</a>
            @endif
        </form>
    </div>

    {{-- Consola Principal: Tabla de licencias con scroll horizontal y vertical --}}
    <section class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="overflow-x-auto scrollbar-thin">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50/80 text-left text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-4 font-bold min-w-[220px]">Empresa / RNC</th>
                        <th class="px-6 py-4 font-bold min-w-[180px]">Plan / Asientos</th>
                        <th class="px-6 py-4 font-bold min-w-[200px]">Vigencia y Salud</th>
                        <th class="px-6 py-4 font-bold min-w-[120px]">Estado</th>
                        <th class="px-6 py-4 font-bold text-right min-w-[250px]">Acciones Rápidas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($licenses as $license)
                        @php
                            $health = $licenseService->getCompanyLicenseHealth($license->company);
                            $occupied = $licenseService->occupiedSeats($license);
                            $occupancyPercent = $license->max_users > 0 ? round(($occupied / $license->max_users) * 100) : 0;
                            $daysLeft = (int) max(0, ceil(now()->floatDiffInDays($license->ends_at, false)));
                            $isExpired = $license->status !== 'active' || ($license->ends_at && $license->ends_at->isPast());
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            {{-- Empresa y RNC --}}
                            <td class="px-6 py-4.5">
                                <strong class="block text-slate-900 font-bold text-sm">{{ $license->company->trade_name ?: $license->company->legal_name }}</strong>
                                <span class="text-xs text-slate-500 font-medium">RNC: {{ $license->company->tax_id ?: 'No registrado' }}</span>
                            </td>

                            {{-- Licencia y Asientos --}}
                            <td class="px-6 py-4.5">
                                <span class="font-bold text-slate-800">{{ $license->name }}</span>
                                <span class="block text-xs text-slate-500">Plan: {{ $license->commercialPlan->name ?? 'Sin plan asignado' }} · {{ $license->max_stations }} estaciones</span>
                                @php
                                    $planModules = $license->commercialPlan;
                                    $moduleNames = $planModules && $planModules->modules_configured
                                        ? $planModules->modules->pluck('name')
                                        : collect(config('access.baseline_modules', []))->map(fn ($key) => config("access.modules.$key.name"))->filter();
                                @endphp
                                <span class="mt-1 block text-[11px] leading-4 text-slate-500">{{ $moduleNames->take(4)->implode(' · ') }}@if($moduleNames->count() > 4) y {{ $moduleNames->count() - 4 }} más @endif</span>
                                <div class="mt-1.5 flex items-center gap-2.5">
                                    <div class="w-24 bg-slate-200 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-blue-600 h-1.5 rounded-full w-0 transition-all duration-700" data-bar-width="{{ min(100, $occupancyPercent) }}"></div>
                                    </div>
                                    <span class="text-xs text-slate-500 font-semibold whitespace-nowrap">{{ $occupied }}/{{ $license->max_users }}</span>
                                </div>
                                @php($fiscalUsage = $licenseService->getFiscalInvoiceUsage($license->company_id))
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <span class="font-semibold {{ $fiscalUsage['is_limit_reached'] ? 'text-amber-800 font-bold' : 'text-slate-600' }}">e-CF: {{ $fiscalUsage['used'] }} / {{ $fiscalUsage['included'] }}@if($fiscalUsage['hard_max']) (Tope {{ $fiscalUsage['hard_max'] }})@endif</span>
                                    @if($fiscalUsage['extra'] > 0)
                                        <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-black text-amber-900">+{{ $fiscalUsage['extra'] }} extras (RD$ {{ number_format($fiscalUsage['extra_amount'], 2) }})</span>
                                    @endif
                                </div>
                            </td>

                            {{-- Vigencia y Medidor Circular SVG --}}
                            <td class="px-6 py-4.5">
                                <div class="flex items-center gap-3">
                                    {{-- Círculo dinámico de progreso SVG --}}
                                    <svg class="h-6 w-6 -rotate-90 flex-none" viewBox="0 0 24 24" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.8" fill="none" class="{{ $health['track_class'] }}" />
                                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.8" fill="none" stroke-linecap="round"
                                            class="{{ $health['progress_class'] }}"
                                            stroke-dasharray="56.55"
                                            stroke-dashoffset="{{ $health['dash_offset'] }}" />
                                    </svg>
                                    <div>
                                        <span class="block text-xs font-bold text-slate-900">{{ $license->ends_at ? $license->ends_at->format('d/m/Y') : 'Sin fecha' }}</span>
                                        <span class="block text-[11px] font-semibold {{ $health['text_class'] }}">
                                            @if($isExpired)
                                                Vencida
                                            @else
                                                {{ $daysLeft }} {{ $daysLeft === 1 ? 'día restante' : 'días restantes' }}
                                            @endif
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Estado con badge --}}
                            <td class="px-6 py-4.5">
                                @if($license->status === 'active' && !$isExpired)
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Activa
                                    </span>
                                @elseif($license->status === 'suspended')
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Suspendida
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold bg-red-50 text-red-700 border border-red-200 whitespace-nowrap">
                                        <span class="h-1.5 w-1.5 rounded-full bg-red-500"></span> Vencida
                                    </span>
                                @endif
                            </td>

                            {{-- Acciones Rápidas en 1 clic --}}
                            <td class="px-6 py-4.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <form method="post" action="{{ route('master.licenses.quick-renew', $license) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="extension" value="monthly">
                                        <button type="submit" class="rounded-xl bg-blue-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-700 transition shadow-2xs" title="Renovar un mes ({{ $license->commercialPlan?->monthlyDays() ?? 30 }} días)">
                                            +1 mes
                                        </button>
                                    </form>
                                    <form method="post" action="{{ route('master.licenses.quick-renew', $license) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="extension" value="1_year">
                                        <button type="submit" class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition shadow-2xs" title="Renovar un año (365 días)">
                                            +1 año
                                        </button>
                                    </form>

                                    {{-- Alternar estado Activa / Suspendida --}}
                                    <form method="post" action="{{ route('master.licenses.toggle-status', $license) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold {{ $license->status === 'active' ? 'text-amber-700 hover:bg-amber-50' : 'text-emerald-700 hover:bg-emerald-50' }} transition shadow-2xs" title="{{ $license->status === 'active' ? 'Suspender acceso' : 'Activar licencia' }}">
                                            {{ $license->status === 'active' ? 'Suspender' : 'Activar' }}
                                        </button>
                                    </form>

                                    {{-- Botón para abrir edición detallada --}}
                                    <button type="button" data-license-toggle="{{ $license->id }}" class="license-edit-toggle-btn rounded-xl border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-100 transition shadow-2xs">
                                        Cambiar plan
                                    </button>
                                </div>
                            </td>
                        </tr>

                        {{-- Fila expandible con el formulario completo de edición --}}
                        <tr id="license-edit-row-{{ $license->id }}" class="hidden bg-slate-50/90 border-y-2 border-slate-200">
                            <td colspan="5" class="space-y-4 p-6">
                                    @include('master.licenses.change-plan', ['license' => $license, 'plans' => $plans])

                                    <form method="post" action="{{ route('master.licenses.update', $license) }}" data-cycle-from-today data-monthly-days="{{ $license->commercialPlan?->monthlyDays() ?? 30 }}" class="space-y-4">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="company_id" value="{{ $license->company_id }}">
                                    
                                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                                        <h3 class="text-sm font-black text-slate-900">
                                            Edición Detallada: {{ $license->name }} · {{ $license->company->trade_name ?: $license->company->legal_name }}
                                        </h3>
                                        <span class="text-xs text-slate-500">ID #{{ $license->id }} · Creada el {{ $license->created_at->format('d/m/Y') }}</span>
                                    </div>

                                    <div class="grid gap-4 md:grid-cols-3 text-left">
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre</span>
                                            <input name="name" value="{{ $license->name }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Fecha Inicio</span>
                                            <input type="datetime-local" name="starts_at" value="{{ $license->starts_at->format('Y-m-d\TH:i') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Cobro</span>
                                            <select name="billing_cycle" data-term-cycle class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                                <option value="">Mantener la fecha escrita</option>
                                                <option value="monthly">Mensual desde hoy</option>
                                                <option value="annual">Anual desde hoy</option>
                                            </select>
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Fecha Vencimiento</span>
                                            <input type="datetime-local" name="ends_at" data-term-end value="{{ $license->ends_at->format('Y-m-d\TH:i') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Límite Usuarios</span>
                                            <input type="number" min="1" name="max_users" value="{{ $license->max_users }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Estado</span>
                                            <select name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                                @foreach(['scheduled'=>'Programada','active'=>'Activa','suspended'=>'Suspendida','expired'=>'Vencida','revoked'=>'Revocada'] as $val => $lbl)
                                                    <option value="{{ $val }}" @selected($license->status === $val)>{{ $lbl }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>

                                    <div class="grid gap-4 md:grid-cols-4 text-left">
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Comprobantes incluidos</span>
                                            <input type="number" min="0" name="max_fiscal_invoices" value="{{ $license->max_fiscal_invoices ?? 50 }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Tope duro mensual</span>
                                            <input type="number" min="0" name="hard_max_fiscal_invoices" value="{{ $license->hard_max_fiscal_invoices }}" placeholder="Ej. 500" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <label class="block">
                                            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Precio RD$ / extra</span>
                                            <input type="number" min="0" step="0.01" name="extra_fiscal_invoice_price" value="{{ $license->extra_fiscal_invoice_price ?? 1.00 }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                        </label>
                                        <div class="flex items-center pt-5">
                                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-bold text-slate-700">
                                                <input type="checkbox" name="allow_overage" value="1" @checked($license->allow_overage ?? true) class="rounded border-slate-300 text-blue-600">
                                                <span>Permitir extras con recargo</span>
                                            </label>
                                        </div>
                                    </div>

                                    <label class="block text-left">
                                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Notas Internas</span>
                                        <textarea name="notes" rows="2" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">{{ $license->notes }}</textarea>
                                    </label>

                                    <div class="flex items-center justify-end gap-2 pt-2">
                                        <button type="button" data-license-toggle="{{ $license->id }}" class="license-edit-toggle-btn rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100">
                                            Cancelar
                                        </button>
                                        <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2 text-xs font-bold text-white hover:bg-blue-700 shadow-xs">
                                            Guardar Cambios de Licencia
                                        </button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-sm font-semibold text-slate-500">
                                No se encontraron licencias con los criterios seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Paginación con parámetros preservados --}}
        @if($licenses->hasPages())
            <div class="border-t border-slate-100 p-4">
                {{ $licenses->links() }}
            </div>
        @endif
    </section>
</div>

{{-- Script para alternar los paneles de edición rápida sin inline JS (CSP compliant) --}}
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    document.querySelectorAll('.license-edit-toggle-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-license-toggle');
            const row = document.getElementById(`license-edit-row-${id}`);
            if (row) {
                row.classList.toggle('hidden');
            }
        });
    });
})();
</script>
@endsection
