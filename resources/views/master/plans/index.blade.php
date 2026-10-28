@extends('layouts.master')
@section('title', 'Planes comerciales · Master')
@section('heading', 'Catálogo de Planes Comerciales')

@section('content')
<div class="space-y-7">
    {{-- Encabezado ejecutivo y alta rápida --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Oferta Pública SaaS</p>
            <h2 class="mt-1 text-2xl font-black text-slate-900">Planes, Precios y Capacidades</h2>
            <p class="mt-1 max-w-3xl text-xs leading-5 text-slate-500">El precio y el texto comercial salen en la página pública. Los módulos marcados son los que aparecen en el menú del cliente. Un plan sin selección propia usa el catálogo base, que ya incluye Clientes, Cotizaciones y Cuentas por cobrar.</p>
        </div>
    </div>

    {{-- Formulario para crear nuevo plan --}}
    <details class="rounded-3xl border border-blue-200 bg-white shadow-sm overflow-hidden" {{ $errors->any() ? 'open' : '' }}>
        <summary class="cursor-pointer p-5 font-black text-blue-700 hover:bg-blue-50/50 flex items-center justify-between transition">
            <span class="flex items-center gap-2">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700 text-sm font-black">+</span>
                <span>Crear Nuevo Plan Comercial</span>
            </span>
            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Desplegar formulario</span>
        </summary>
        <form method="post" action="{{ route('master.plans.store') }}" class="grid gap-5 border-t border-slate-100 p-6 sm:grid-cols-2 lg:grid-cols-4 bg-slate-50/30">
            @csrf
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre del plan</span>
                <input name="name" placeholder="Ej. Empresarial Plus" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Código interno</span>
                <input name="code" placeholder="empresarial-plus (opcional)" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Precio mensual RD$</span>
                <input type="number" name="price" min="0.01" step="0.01" placeholder="2500.00" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Precio anual RD$</span>
                <input type="number" name="annual_price" min="0" step="0.01" placeholder="27000.00" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                <span class="mt-1 block text-[11px] text-slate-500">Vacío: 12 meses con 10% de descuento. El cobro anual activa 365 días.</span>
            </label>
            <input type="hidden" name="currency" value="DOP">
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Días del cobro mensual</span>
                <input type="number" name="billing_period_days" value="30" min="1" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                <span class="mt-1 block text-[11px] text-slate-500">30 días equivalen a un mes. No alarga la licencia a un año.</span>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Usuarios máximos</span>
                <input type="number" name="max_users" value="5" min="1" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Estaciones máximas</span>
                <input type="number" name="max_stations" value="1" min="1" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Comprobantes incluidos</span>
                <input type="number" name="max_fiscal_invoices" value="150" min="0" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900" title="Cantidad de facturas con comprobante fiscal (e-CF / NCF) incluidas en el período">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Tope duro mensual e-CF</span>
                <input type="number" name="hard_max_fiscal_invoices" placeholder="Ej. 500 (vacío = sin tope duro)" min="0" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900" title="Bloquea la emisión al llegar a este techo incluso si permite extras">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Precio RD$ / extra</span>
                <input type="number" name="extra_fiscal_invoice_price" value="1.00" min="0" step="0.01" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900" title="Costo por cada comprobante adicional al superar los incluidos">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Orden de lista</span>
                <input type="number" name="sort_order" value="40" min="0" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <div class="flex items-center gap-6 pt-5 sm:col-span-2 lg:col-span-4">
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-bold text-slate-700">
                    <input type="checkbox" name="allow_overage" value="1" checked class="rounded border-slate-300 text-blue-600">
                    <span>Permitir comprobantes extras (con recargo reflejado en renovación)</span>
                </label>
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-bold text-slate-700">
                    <input type="checkbox" name="featured" value="1" class="rounded border-slate-300 text-blue-600">
                    <span>Destacado</span>
                </label>
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-bold text-slate-700">
                    <input type="checkbox" name="active" value="1" checked class="rounded border-slate-300 text-emerald-600">
                    <span>Activo</span>
                </label>
            </div>
            <label class="block sm:col-span-2 lg:col-span-4">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Descripción comercial</span>
                <textarea name="description" rows="2" placeholder="Resumen atractivo para la página de precios..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900"></textarea>
            </label>
            <label class="block sm:col-span-2 lg:col-span-4">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Texto comercial de la landing (uno por línea, no activa módulos)</span>
                <textarea name="features_text" rows="4" placeholder="Ventas y cierres de turno&#10;Control de inventario y tanques&#10;Facturación electrónica con QR..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900 font-mono text-xs"></textarea>
            </label>
            @include('master.plans.modules', ['pickerId' => 'plan-new', 'selectedModuleIds' => $baselineModuleIds, 'selectedPermissionIds' => []])
            <div class="sm:col-span-2 lg:col-span-4">
                <button class="rounded-xl bg-blue-600 px-6 py-3 font-bold text-white hover:bg-blue-700 transition shadow-xs">
                    Crear y Publicar Plan
                </button>
            </div>
        </form>
    </details>

    {{-- Catálogo de planes en tarjetas ejecutivas --}}
    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($plans as $plan)
            <article class="flex flex-col justify-between rounded-3xl border {{ $plan->active ? 'border-slate-200 bg-white' : 'border-amber-200 bg-amber-50/20' }} p-6 shadow-sm transition hover:shadow-md">
                {{-- Encabezado de la tarjeta --}}
                <div>
                    <div class="flex items-start justify-between gap-3 pb-4 border-b border-slate-100">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $plan->active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $plan->active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                    {{ $plan->active ? 'Publicado' : 'Desactivado' }}
                                </span>
                                @if($plan->featured)
                                    <span class="inline-flex items-center rounded-full bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-extrabold text-amber-800">
                                        ★ DESTACADO
                                    </span>
                                @endif
                            </div>
                            <h3 class="mt-2 text-2xl font-black text-slate-900">{{ $plan->name }}</h3>
                            <p class="text-xs font-mono font-semibold text-slate-400">{{ $plan->code }}</p>
                        </div>
                        <form method="post" action="{{ route('master.plans.toggle', $plan) }}">
                            @csrf @method('PATCH')
                            <button class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition shadow-2xs">
                                {{ $plan->active ? 'Desactivar' : 'Activar' }}
                            </button>
                        </form>
                    </div>

                    {{-- Precio y período --}}
                    <div class="mt-4 grid gap-2 sm:grid-cols-2">
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                            <p class="text-[10px] font-bold uppercase text-slate-400">Mensual · {{ $plan->monthlyDays() }} días</p>
                            <p class="mt-1 text-xl font-black text-slate-950">RD$ {{ number_format((float) $plan->price, 2) }}</p>
                        </div>
                        <div class="rounded-xl border border-blue-100 bg-blue-50/60 p-3">
                            <p class="text-[10px] font-bold uppercase text-blue-600">Anual · 365 días</p>
                            <p class="mt-1 text-xl font-black text-slate-950">RD$ {{ number_format($plan->listedAnnualPrice(), 2) }}</p>
                            @if($plan->annual_price === null)
                                <p class="text-[10px] font-semibold text-blue-700">12 meses con 10% de descuento</p>
                            @endif
                        </div>
                    </div>

                    {{-- Especificaciones clave en píldoras --}}
                    <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-2.5">
                            <span class="block text-slate-400 font-semibold uppercase text-[10px]">Capacidad</span>
                            <strong class="text-slate-800 font-bold">{{ $plan->max_users }} {{ $plan->max_users === 1 ? 'usuario' : 'usuarios' }}</strong>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-2.5">
                            <span class="block text-slate-400 font-semibold uppercase text-[10px]">Estaciones</span>
                            <strong class="text-slate-800 font-bold">{{ $plan->max_stations }} {{ $plan->max_stations === 1 ? 'estación' : 'estaciones' }}</strong>
                        </div>
                        <div class="rounded-xl bg-blue-50/50 border border-blue-100 p-2.5">
                            <span class="block text-blue-600 font-semibold uppercase text-[10px]">Comprobantes</span>
                            <strong class="text-blue-900 font-bold">{{ number_format($plan->max_fiscal_invoices ?? 50) }} incl.@if($plan->hard_max_fiscal_invoices) · Tope {{ number_format($plan->hard_max_fiscal_invoices) }}@endif</strong>
                        </div>
                        <div class="rounded-xl bg-blue-50/50 border border-blue-100 p-2.5">
                            <span class="block text-blue-600 font-semibold uppercase text-[10px]">Cargo por Extra</span>
                            <strong class="text-blue-900 font-bold">RD$ {{ number_format($plan->extra_fiscal_invoice_price ?? 1.00, 2) }}</strong>
                        </div>
                    </div>

                    {{-- Descripción --}}
                    @if($plan->description)
                        <p class="mt-4 text-xs leading-5 text-slate-600 bg-slate-50/60 rounded-xl p-3 border border-slate-100">
                            {{ $plan->description }}
                        </p>
                    @endif

                    @php
                        $catalog = $moduleGroups->flatten(1);
                        $includedModules = $plan->modules_configured
                            ? $catalog->whereIn('id', $plan->modules->pluck('id')->all())
                            : $catalog->whereIn('id', $baselineModuleIds);
                    @endphp
                    <div class="mt-4 border-t border-slate-100 pt-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Módulos del menú</p>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $plan->modules_configured ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-800' }}">
                                {{ $plan->modules_configured ? 'Selección propia' : 'Catálogo base' }}
                            </span>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @forelse($includedModules as $module)
                                <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-800">{{ $module->name }}</span>
                            @empty
                                <span class="text-xs text-slate-500">Sin módulos comerciales.</span>
                            @endforelse
                        </div>
                    </div>

                    {{-- Lista de características con checkmarks --}}
                    @if(!empty($plan->features))
                        <div class="mt-4 border-t border-slate-100 pt-3">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Texto comercial</p>
                            <ul class="space-y-1.5 text-xs text-slate-700">
                                @foreach($plan->features as $feature)
                                    <li class="flex items-center gap-2">
                                        <span class="text-emerald-500 font-black">✓</span>
                                        <span>{{ $feature }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                {{-- Editor colapsable en la tarjeta --}}
                <div class="mt-5 border-t border-slate-100 pt-4">
                    <details class="group">
                        <summary class="cursor-pointer list-none flex items-center justify-between rounded-xl bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition">
                            <span>Editar Parámetros del Plan</span>
                            <span class="transition group-open:rotate-180">▾</span>
                        </summary>

                        <form method="post" action="{{ route('master.plans.update', $plan) }}" class="mt-4 space-y-3 rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                            @csrf @method('PUT')
                            <input type="hidden" name="currency" value="DOP">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Nombre</span>
                                    <input name="name" value="{{ $plan->name }}" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Código</span>
                                    <input name="code" value="{{ $plan->code }}" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Precio mensual RD$</span>
                                    <input type="number" name="price" value="{{ $plan->price }}" min="0.01" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Precio anual RD$</span>
                                    <input type="number" name="annual_price" value="{{ $plan->annual_price }}" min="0" step="0.01" placeholder="12 meses − 10%" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block sm:col-span-2">
                                    <span class="text-[11px] font-bold text-slate-600">Días del mes</span>
                                    <input type="number" name="billing_period_days" value="{{ $plan->billing_period_days }}" min="1" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Usuarios</span>
                                    <input type="number" name="max_users" value="{{ $plan->max_users }}" min="1" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Estaciones</span>
                                    <input type="number" name="max_stations" value="{{ $plan->max_stations }}" min="1" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Orden</span>
                                    <input type="number" name="sort_order" value="{{ $plan->sort_order }}" min="0" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Incluidos</span>
                                    <input type="number" name="max_fiscal_invoices" value="{{ $plan->max_fiscal_invoices ?? 50 }}" min="0" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Tope duro</span>
                                    <input type="number" name="hard_max_fiscal_invoices" value="{{ $plan->hard_max_fiscal_invoices }}" min="0" placeholder="Ej. 500" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold text-slate-600">Precio RD$ / extra</span>
                                    <input type="number" name="extra_fiscal_invoice_price" value="{{ $plan->extra_fiscal_invoice_price ?? 1.00 }}" min="0" step="0.01" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                </label>
                            </div>
                            <div class="flex items-center gap-4 py-1">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-bold text-slate-700">
                                    <input type="checkbox" name="allow_overage" value="1" @checked($plan->allow_overage ?? true) class="rounded border-slate-300 text-blue-600">
                                    <span>Permitir extras con recargo en renovación</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-bold text-slate-700">
                                    <input type="checkbox" name="featured" value="1" @checked($plan->featured) class="rounded border-slate-300 text-blue-600">
                                    <span>Destacado</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-bold text-slate-700">
                                    <input type="checkbox" name="active" value="1" @checked($plan->active) class="rounded border-slate-300 text-emerald-600">
                                    <span>Activo</span>
                                </label>
                            </div>
                            <label class="block">
                                <span class="text-[11px] font-bold text-slate-600">Descripción</span>
                                <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">{{ $plan->description }}</textarea>
                            </label>
                            <label class="block">
                                <span class="text-[11px] font-bold text-slate-600">Texto comercial (una por línea)</span>
                                <textarea name="features_text" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 font-mono text-xs text-slate-900">{{ implode("\n", $plan->features ?? []) }}</textarea>
                            </label>
                            @include('master.plans.modules', [
                                'pickerId' => 'plan-'.$plan->id,
                                'selectedModuleIds' => $plan->modules_configured ? $plan->modules->pluck('id')->all() : $baselineModuleIds,
                                'selectedPermissionIds' => $plan->modules_configured ? $plan->permissions->pluck('id')->all() : [],
                            ])
                            <button class="w-full rounded-xl bg-slate-900 py-2.5 text-xs font-bold text-white hover:bg-slate-800 transition">
                                Guardar Cambios en {{ $plan->name }}
                            </button>
                        </form>
                    </details>
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection
