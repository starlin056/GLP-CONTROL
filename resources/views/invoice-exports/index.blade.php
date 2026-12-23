@extends('layouts.app')
@section('title', 'Exportar facturas · GLP Control')
@section('heading', 'Exportar facturas')

@section('content')
@php
    $fromLabel = $filters['from_carbon']->format('d/m/Y');
    $toLabel = $filters['to_carbon']->format('d/m/Y');
    $periodText = $fromLabel === $toLabel ? $fromLabel : "{$fromLabel} al {$toLabel}";

    $presets = [
        ['label' => 'Hoy', 'from' => now()->toDateString(), 'to' => now()->toDateString()],
        ['label' => 'Últimos 7 días', 'from' => now()->subDays(6)->toDateString(), 'to' => now()->toDateString()],
        ['label' => 'Este mes', 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()],
        ['label' => 'Mes anterior', 'from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
        ['label' => 'Últimos 30 días', 'from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()],
        ['label' => 'Este año', 'from' => now()->startOfYear()->toDateString(), 'to' => now()->endOfYear()->toDateString()],
    ];

    $defaultScope = $isProductionEcfCompany ? 'electronic_sales' : 'sales';
    $defaultEcfEnv = $isProductionEcfCompany ? 'production' : 'all';

    $baseFilterQuery = array_filter([
        'scope' => $filters['scope'] !== $defaultScope ? $filters['scope'] : null,
        'ecf_env' => $filters['ecf_env'] !== $defaultEcfEnv ? $filters['ecf_env'] : null,
        'document_type' => $filters['document_type'],
        'status' => $filters['status'],
        'payment_method' => $filters['payment_method'],
        'station_id' => $filters['station_id'],
        'search' => $filters['search'],
    ], static fn ($v) => $v !== null && $v !== '');

    $hasExtraFilters = $filters['scope'] !== $defaultScope
        || $filters['ecf_env'] !== $defaultEcfEnv
        || filled($filters['document_type'])
        || filled($filters['status'])
        || filled($filters['payment_method'])
        || filled($filters['station_id'])
        || filled($filters['search']);

    $isStrictProductionFilter = in_array($filters['scope'], ['electronic_sales', 'electronic_all'], true)
        && in_array($filters['ecf_env'], ['production', 'production_accepted'], true);
@endphp

<div class="space-y-6" data-invoice-export-page>
    <header class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Descarga masiva y respaldo contable</p>
            <h1 class="mt-1 text-3xl font-black text-slate-900">Exportar facturas vendidas</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-500">
                Seleccione un rango de fechas (ej. <b>01/11/2026 al 30/11/2026</b>) o marque facturas específicas para descargarlas en <b>archivo comprimido (ZIP)</b>, <b>un único PDF consolidado</b> o <b>libro Excel (.xlsx)</b>.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('invoice_control.view')
                <a href="{{ route('invoice-control.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-sm hover:bg-slate-50">← Control de facturas</a>
            @endcan
            @can('sales.view')
                <a href="{{ route('sales.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-sm hover:bg-slate-50">Punto de venta</a>
            @endcan
        </div>
    </header>

    @if(session('status'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-bold">No se pudo completar la exportación:</p>
            <ul class="mt-2 list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Filtros y selección de rango --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-black text-slate-900">Período y filtros de selección</h2>
                    @if($isStrictProductionFilter)
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-black text-emerald-800">
                            ● Producción DGII (eCF · Serie E) — Excluye Serie B y pruebas
                        </span>
                    @endif
                </div>
                <p class="mt-0.5 text-xs text-slate-500">Rango activo: <b class="text-slate-800">{{ $periodText }}</b> · {{ $scopeLabels[$filters['scope']] ?? $filters['scope'] }} · {{ $ecfEnvLabels[$filters['ecf_env']] ?? $filters['ecf_env'] }}</p>
            </div>
            <div class="flex flex-wrap gap-1.5" aria-label="Accesos rápidos de período">
                @foreach($presets as $preset)
                    @php
                        $isCurrentPreset = $filters['date_from'] === $preset['from'] && $filters['date_to'] === $preset['to'];
                    @endphp
                    <a
                        href="{{ route('invoice-exports.index', array_merge($baseFilterQuery, ['date_from' => $preset['from'], 'date_to' => $preset['to']])) }}"
                        class="rounded-xl px-3 py-1.5 text-xs font-bold transition {{ $isCurrentPreset ? 'bg-slate-900 text-white shadow-sm' : 'border border-slate-200 bg-slate-50 text-slate-700 hover:bg-blue-50 hover:text-blue-700 hover:border-blue-200' }}"
                    >{{ $preset['label'] }}</a>
                @endforeach
            </div>
        </div>

        <form method="get" action="{{ route('invoice-exports.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8 items-end">
            <label class="text-xs font-bold text-slate-700">
                Desde
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </label>
            <label class="text-xs font-bold text-slate-700">
                Hasta
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </label>
            <label class="text-xs font-bold text-slate-700 sm:col-span-2 lg:col-span-2">
                Serie / Alcance
                <select name="scope" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    @foreach($scopeLabels as $scopeKey => $scopeText)
                        <option value="{{ $scopeKey }}" @selected($filters['scope'] === $scopeKey)>{{ $scopeText }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-bold text-slate-700 sm:col-span-2 lg:col-span-2">
                Ambiente DGII (e-CF)
                <select name="ecf_env" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    @foreach($ecfEnvLabels as $envKey => $envText)
                        <option value="{{ $envKey }}" @selected($filters['ecf_env'] === $envKey)>{{ $envText }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-bold text-slate-700 sm:col-span-1 lg:col-span-2">
                Tipo comprobante
                <select name="document_type" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    <option value="">Todos los del alcance</option>
                    @foreach($documentTypes as $code => $label)
                        <option value="{{ $code }}" @selected($filters['document_type'] === $code)>{{ $code }} · {{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-bold text-slate-700 xl:col-span-2">
                Estado
                <select name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    <option value="">Emitidas y anuladas</option>
                    <option value="issued" @selected($filters['status'] === 'issued')>Solo emitidas vigentes</option>
                    <option value="voided" @selected($filters['status'] === 'voided')>Solo anuladas</option>
                </select>
            </label>
            <label class="text-xs font-bold text-slate-700 xl:col-span-2">
                Método de pago
                <select name="payment_method" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    <option value="">Todos los métodos</option>
                    @foreach($paymentMethods as $pmKey => $pmLabel)
                        <option value="{{ $pmKey }}" @selected($filters['payment_method'] === $pmKey)>{{ $pmLabel }}</option>
                    @endforeach
                </select>
            </label>
            @if($stations->count() > 1)
                <label class="text-xs font-bold text-slate-700 xl:col-span-2">
                    Sucursal
                    <select name="station_id" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                        <option value="">Todas</option>
                        @foreach($stations as $st)
                            <option value="{{ $st->id }}" @selected((int) $filters['station_id'] === (int) $st->id)>{{ $st->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="text-xs font-bold text-slate-700 sm:col-span-2 lg:col-span-2 {{ $stations->count() <= 1 ? 'xl:col-span-4' : 'xl:col-span-2' }}">
                Buscar (NCF, venta, cliente o RNC)
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Ej. E31, VTA-, RNC o nombre" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
            </label>
            <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-4 xl:col-span-8 justify-end pt-1">
                @if($hasExtraFilters)
                    <a href="{{ route('invoice-exports.index', ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to']]) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50">Limpiar filtros</a>
                @endif
                <button type="submit" class="rounded-xl bg-slate-900 px-5 py-2.5 text-xs font-black text-white shadow-sm hover:bg-slate-800">Aplicar filtros</button>
            </div>
        </form>
    </section>

    {{-- Tarjetas KPI del período --}}
    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Resumen de facturas seleccionadas">
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Facturas en el rango</p>
            <p class="mt-2 text-3xl font-black text-slate-950">{{ number_format($summary['total_count']) }}</p>
            <p class="mt-1 text-xs text-slate-500">
                <span class="font-bold text-emerald-700">{{ number_format($summary['valid_count']) }} vigentes</span>
                · <span class="font-bold {{ $summary['voided_count'] > 0 ? 'text-red-600' : 'text-slate-400' }}">{{ number_format($summary['voided_count']) }} anuladas</span>
            </p>
        </article>
        <article class="rounded-2xl border border-blue-200 bg-blue-50/70 p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-blue-700">Total neto vendido</p>
            <p class="mt-2 text-3xl font-black text-blue-950">RD$ {{ number_format($summary['net_total'], 2) }}</p>
            <p class="mt-1 text-xs text-blue-800">Subtotal RD$ {{ number_format($summary['net_subtotal'], 2) }} · ITBIS RD$ {{ number_format($summary['net_tax'], 2) }}</p>
        </article>
        <article class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-700">Galones netos</p>
            <p class="mt-2 text-3xl font-black text-emerald-950">{{ number_format($summary['net_gallons'], 2) }}</p>
            <p class="mt-1 text-xs text-emerald-800">Despacho vigente del período</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Por tipo de comprobante</p>
            <div class="mt-2.5 flex flex-wrap gap-1.5">
                @forelse($summary['by_type'] as $typeRow)
                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-800">
                        <span>{{ $typeRow['type'] }}</span>
                        <span class="rounded-full bg-slate-900 px-1.5 py-0.2 text-[10px] text-white">{{ $typeRow['count'] }}</span>
                    </span>
                @empty
                    <span class="text-xs text-slate-400">Sin comprobantes en este rango</span>
                @endforelse
            </div>
        </article>
    </section>

    {{-- Centro de Descarga (ZIP / PDF Consolidado / Excel) --}}
    <section class="rounded-3xl border border-blue-200 bg-gradient-to-br from-white via-blue-50/50 to-slate-50 p-6 shadow-sm space-y-5" data-invoice-export-container>
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Centro de descargas</p>
                <h2 class="mt-1 text-xl font-black text-slate-900">Elige el formato de exportación</h2>
                <p class="mt-1 text-xs text-slate-600" data-export-scope-label data-total-filtered="{{ $summary['total_count'] }}" data-period-text="{{ $periodText }}">
                    @if($summary['total_count'] > 0)
                        Se exportarán <b>todas las {{ number_format($summary['total_count']) }} factura(s)</b> del período <b>{{ $periodText }}</b>. También puede marcar filas específicas abajo para descargar solo las seleccionadas.
                    @else
                        No hay facturas en el rango <b>{{ $periodText }}</b>. Ajuste las fechas o filtros para habilitar las descargas.
                    @endif
                </p>
            </div>
            <button type="button" data-export-clear-selection class="hidden w-fit rounded-xl border border-blue-300 bg-white px-3.5 py-2 text-xs font-bold text-blue-700 hover:bg-blue-50">
                Volver a todas ({{ number_format($summary['total_count']) }})
            </button>
        </div>

        <form
            id="invoice-export-form"
            data-invoice-export-form
            method="post"
            action="{{ route('invoice-exports.zip') }}"
            data-prepare-url="{{ route('invoice-exports.prepare') }}"
            data-zip-url="{{ route('invoice-exports.zip') }}"
            data-pdf-url="{{ route('invoice-exports.pdf') }}"
            data-excel-url="{{ route('invoice-exports.excel') }}"
            data-email-url="{{ route('invoice-exports.email') }}"
            data-email-test-url="{{ route('invoice-exports.email-test') }}"
            data-total-filtered="{{ $summary['total_count'] }}"
            data-max-pdf="{{ $maxConsolidatedPdf }}"
            class="space-y-4"
        >
            @csrf
            <input type="hidden" name="date_from" value="{{ $filters['date_from'] }}">
            <input type="hidden" name="date_to" value="{{ $filters['date_to'] }}">
            <input type="hidden" name="scope" value="{{ $filters['scope'] }}">
            <input type="hidden" name="ecf_env" value="{{ $filters['ecf_env'] }}">
            <input type="hidden" name="document_type" value="{{ $filters['document_type'] ?? '' }}">
            <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
            <input type="hidden" name="payment_method" value="{{ $filters['payment_method'] ?? '' }}">
            <input type="hidden" name="station_id" value="{{ $filters['station_id'] ?? '' }}">
            <input type="hidden" name="search" value="{{ $filters['search'] ?? '' }}">
            <input type="hidden" name="invoice_ids" value="" data-export-ids-input>

            <div class="flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white/90 px-4 py-3 text-xs">
                <label class="inline-flex cursor-pointer items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="include_summary_cover" value="1" checked class="h-4 w-4 rounded accent-blue-600" data-export-cover-toggle>
                    <span>Incluir portada con resumen contable en el PDF consolidado</span>
                </label>
                @if($summary['total_count'] > $maxConsolidatedPdf)
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-900">
                        PDF consolidado: máx. {{ $maxConsolidatedPdf }} facturas por archivo (use ZIP o seleccione hasta {{ $maxConsolidatedPdf }} filas)
                    </span>
                @endif
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                {{-- 1. ZIP Comprimido --}}
                <button
                    type="submit"
                    formaction="{{ route('invoice-exports.zip') }}"
                    data-export-action="zip"
                    @disabled($summary['total_count'] === 0)
                    class="group flex flex-col justify-between rounded-2xl border border-slate-900 bg-slate-900 p-5 text-left text-white shadow-sm transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-45"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-emerald-400">
                            <x-icon name="download" class="h-5 w-5"/>
                        </span>
                        <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider text-slate-100">.ZIP</span>
                    </div>
                    <div class="mt-4">
                        <p class="text-base font-black">Archivo Comprimido (ZIP)</p>
                        <p class="mt-1 text-xs leading-5 text-slate-300">Cada factura en su propio PDF organizada por mes y tipo, más Excel (.xlsx) e índices CSV.</p>
                    </div>
                </button>

                {{-- 2. PDF Consolidado --}}
                <button
                    type="submit"
                    formaction="{{ route('invoice-exports.pdf') }}"
                    data-export-action="pdf"
                    @disabled($summary['total_count'] === 0)
                    class="group flex flex-col justify-between rounded-2xl border border-blue-600 bg-blue-600 p-5 text-left text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-45"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white">
                            <x-icon name="invoice-control" class="h-5 w-5"/>
                        </span>
                        <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider text-white">.PDF</span>
                    </div>
                    <div class="mt-4">
                        <p class="text-base font-black">PDF con Todas las Facturas</p>
                        <p class="mt-1 text-xs leading-5 text-blue-100">Un solo archivo PDF listo para imprimir o archivar con todas las facturas seleccionadas (1 por página).</p>
                    </div>
                </button>

                {{-- 3. Libro Excel (.xlsx) --}}
                <button
                    type="submit"
                    formaction="{{ route('invoice-exports.excel') }}"
                    data-export-action="excel"
                    @disabled($summary['total_count'] === 0)
                    class="group flex flex-col justify-between rounded-2xl border border-emerald-600 bg-emerald-600 p-5 text-left text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-45"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white">
                            <x-icon name="report" class="h-5 w-5"/>
                        </span>
                        <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider text-white">.XLSX</span>
                    </div>
                    <div class="mt-4">
                        <p class="text-base font-black">Libro Excel (.xlsx)</p>
                        <p class="mt-1 text-xs leading-5 text-emerald-50">Archivo Excel con 3 hojas (Facturas, Resumen contable y Detalle de ítems), totales y autofiltro.</p>
                    </div>
                </button>
            </div>

            {{-- 4. Envío directo por correo electrónico al contable --}}
            <div class="rounded-2xl border border-indigo-200 bg-white p-5 shadow-xs space-y-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-[11px] font-black uppercase tracking-widest text-indigo-600">Envío directo por correo electrónico</p>
                        <h3 class="mt-0.5 text-base font-black text-slate-900">Enviar paquete contable al correo del contable</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Envía el archivo comprimido (ZIP) junto con el libro Excel (<code>.xlsx</code>) y/o el PDF consolidado desde el correo oficial del sistema (<code>{{ $officialSenderEmail ?? config('mail.from.address') }}</code>). Adjunta directo hasta {{ (int) config('mail.invoice_export_max_attachment_mb', 12) }} MB y genera automáticamente enlace seguro para archivos grandes.</p>
                    </div>
                    <span class="w-fit rounded-full bg-indigo-50 px-3 py-1 text-[11px] font-bold text-indigo-700 border border-indigo-200">{{ $officialSenderEmail ?? config('mail.from.address') }}</span>
                </div>

                <div class="grid gap-3 md:grid-cols-12 items-end">
                    <label class="text-xs font-bold text-slate-700 md:col-span-4">
                        Correo(s) destino (contable)
                        <input
                            type="text"
                            name="recipient_email"
                            value="{{ old('recipient_email', $defaultRecipientEmail) }}"
                            placeholder="contable@empresa.com, copia@empresa.com"
                            data-export-recipient-email
                            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold"
                        >
                    </label>
                    <label class="text-xs font-bold text-slate-700 md:col-span-4">
                        Archivos a enviar en el correo
                        <select name="email_package" data-export-email-package class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold">
                            @foreach($emailPackages as $pkgKey => $pkgLabel)
                                <option value="{{ $pkgKey }}" @selected(old('email_package', 'zip_excel') === $pkgKey)>{{ $pkgLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-bold text-slate-700 md:col-span-4">
                        Nota opcional para el contable
                        <input
                            type="text"
                            name="email_note"
                            value="{{ old('email_note') }}"
                            maxlength="400"
                            placeholder="Ej. Facturas del {{ $periodText }} para 607"
                            data-export-email-note
                            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs"
                        >
                    </label>
                    <div class="flex flex-wrap items-center justify-between gap-3 md:col-span-12 pt-1">
                        <div class="space-y-1.5">
                            <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-bold text-indigo-900">
                                <input type="checkbox" name="save_recipients" value="1" checked data-export-save-recipients class="h-4 w-4 rounded accent-indigo-600">
                                <span>Guardar automáticamente estos correos para el envío mensual (Día 1 · 01:00–05:00 AM)</span>
                            </label>
                            <p class="text-[11px] text-slate-500">
                                Puede ingresar hasta 5 correos separados por coma (<code>,</code>). Si lo deja vacío, se usarán los correos guardados abajo.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                data-export-email-test
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs font-bold text-indigo-800 transition hover:bg-indigo-100"
                            >
                                <span>Probar SMTP rápido</span>
                            </button>
                            <button
                                type="submit"
                                formaction="{{ route('invoice-exports.email') }}"
                                data-export-action="email"
                                @disabled($summary['total_count'] === 0)
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-xs font-black text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-45"
                            >
                                <span>Enviar paquete por correo</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        {{-- Barra de progreso en vivo --}}
        <div data-export-progress class="hidden rounded-2xl border border-blue-200 bg-white p-4 space-y-2.5">
            <div class="flex items-center justify-between gap-2 text-xs">
                <span data-export-msg class="font-bold text-slate-700">Preparando exportación...</span>
                <span data-export-pct class="font-black text-blue-700">0%</span>
            </div>
            <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                <div data-export-bar class="h-full w-0 rounded-full bg-blue-600 transition-all duration-200"></div>
            </div>
            <a data-export-link href="#" class="hidden inline-flex items-center gap-1.5 text-xs font-bold text-blue-700 underline">
                Descargar archivo manualmente
            </a>
            <div data-export-files-list class="hidden space-y-1.5 pt-1 text-xs"></div>
        </div>
    </section>

    {{-- Automatización Mensual: Día 1 de cada mes entre 01:00 AM y 05:00 AM --}}
    <section class="rounded-3xl border border-emerald-200 bg-white p-6 shadow-sm space-y-5" aria-label="Envío automático mensual de facturas">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between border-b border-slate-100 pb-4">
            <div>
                <p class="text-[11px] font-black uppercase tracking-widest text-emerald-700">Automatización mensual programada</p>
                <h2 class="mt-0.5 text-lg font-black text-slate-900">Envío automático el Día 1 de cada mes (01:00 AM – 05:00 AM)</h2>
                <p class="mt-1 text-xs text-slate-600">
                    Todos los días <strong>1 de cada mes</strong> en horario nocturno (<strong>01:00 AM a 05:00 AM</strong> hora RD), el sistema compila automáticamente todas las facturas del mes calendario anterior y las envía con archivo adjunto desde <code>{{ $officialSenderEmail ?? config('mail.from.address') }}</code> a todos los correos guardados activos.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($company->monthly_auto_send_enabled ?? true)
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-black text-emerald-800 border border-emerald-200">Activo · Día 1 (01:00–05:00 AM)</span>
                @else
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-black text-slate-600 border border-slate-200">Pausado</span>
                @endif
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-12">
            {{-- Columna izquierda: Configuración del envío automático --}}
            <form method="post" action="{{ route('invoice-exports.schedule.update') }}" class="lg:col-span-5 rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3.5">
                @csrf
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-900">Preferencias del envío automático</h3>
                    <span class="rounded-full bg-white px-2.5 py-0.5 text-[10px] font-bold text-slate-600 border border-slate-200">01:00 – 05:00 AM</span>
                </div>

                <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white p-3 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="monthly_auto_send_enabled" value="1" @checked(old('monthly_auto_send_enabled', $company->monthly_auto_send_enabled ?? true)) class="mt-0.5 h-4 w-4 rounded accent-emerald-600">
                    <span>Activar envío automático el día 1 de cada mes con el cierre completo del mes anterior</span>
                </label>

                <label class="block text-xs font-bold text-slate-700">
                    Archivo adjunto predeterminado
                    <select name="monthly_auto_send_package" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                        @foreach($emailPackages as $pkgKey => $pkgLabel)
                            <option value="{{ $pkgKey }}" @selected(old('monthly_auto_send_package', $company->monthly_auto_send_package ?: 'zip_excel') === $pkgKey)>{{ $pkgLabel }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block text-xs font-bold text-slate-700">
                    Nota fija opcional en el correo mensual
                    <input type="text" name="monthly_auto_send_note" value="{{ old('monthly_auto_send_note', $company->monthly_auto_send_note) }}" maxlength="400" placeholder="Ej. Cierre mensual automático de facturas Peguero Gas" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                </label>

                <button type="submit" class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-black text-white shadow-sm hover:bg-emerald-700 transition">
                    Guardar configuración automática
                </button>
            </form>

            {{-- Columna derecha: Correos guardados que recibirán el envío todos los meses --}}
            <div class="lg:col-span-7 rounded-2xl border border-slate-200 bg-white p-4 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">Correos guardados para envío mensual ({{ $savedRecipients->where('active', true)->count() }} activo{{ $savedRecipients->where('active', true)->count() === 1 ? '' : 's' }})</h3>
                        <p class="text-[11px] text-slate-500">Cada correo al que envíe facturas arriba se guarda aquí automáticamente. También puede agregar, pausar o eliminar correos.</p>
                    </div>
                </div>

                <form method="post" action="{{ route('invoice-exports.recipients.store') }}" class="grid gap-2.5 sm:grid-cols-12 items-end">
                    @csrf
                    <label class="text-xs font-bold text-slate-700 sm:col-span-6">
                        Agregar correo(s)
                        <input type="text" name="email" value="{{ old('email') }}" required placeholder="contabilidad@peguerogas.com" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    </label>
                    <label class="text-xs font-bold text-slate-700 sm:col-span-4">
                        Etiqueta (opcional)
                        <input type="text" name="label" value="{{ old('label') }}" maxlength="100" placeholder="Ej. Contabilidad" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                    </label>
                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full rounded-xl bg-slate-900 px-3 py-2 text-xs font-black text-white hover:bg-slate-800 transition">
                            Guardar
                        </button>
                    </div>
                </form>

                @if($errors->has('recipient_add'))
                    <p class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-bold text-red-700">{{ $errors->first('recipient_add') }}</p>
                @endif

                @if($savedRecipients->isEmpty())
                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-center text-xs text-slate-500">
                        Todavía no hay correos guardados explícitamente. Agregue uno arriba o envíe un paquete por correo para guardarlo automáticamente.
                    </div>
                @else
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
                        @foreach($savedRecipients as $rec)
                            <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 {{ $rec->active ? 'bg-white' : 'bg-slate-50/80 opacity-75' }}">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-slate-900 break-all">{{ $rec->email }}</span>
                                        @if($rec->label)
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">{{ $rec->label }}</span>
                                        @endif
                                        @if($rec->active)
                                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-black text-emerald-800">Activo</span>
                                        @else
                                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black text-amber-800">Pausado</span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-[11px] text-slate-500">
                                        @if($rec->last_sent_at)
                                            Último envío: {{ $rec->last_sent_at->timezone('America/Santo_Domingo')->format('d/m/Y H:i') }}
                                        @else
                                            Programado para el próximo día 1 (01:00–05:00 AM)
                                        @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <form method="post" action="{{ route('invoice-exports.recipients.toggle', $rec) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100">
                                            {{ $rec->active ? 'Pausar' : 'Activar' }}
                                        </button>
                                    </form>
                                    <form method="post" action="{{ route('invoice-exports.recipients.destroy', $rec) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100">
                                            Eliminar
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @if($recentMonthlyDispatches->isNotEmpty())
            <div class="rounded-2xl border border-slate-200 overflow-hidden">
                <div class="border-b border-slate-100 bg-slate-50 px-4 py-2.5">
                    <h3 class="text-xs font-black uppercase tracking-wider text-slate-600">Historial reciente de envíos automáticos mensuales</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs">
                        <thead class="bg-white text-left text-[11px] uppercase text-slate-500 border-b border-slate-100">
                            <tr>
                                <th class="px-4 py-2.5">Mes enviado</th>
                                <th class="px-4 py-2.5">Estado</th>
                                <th class="px-4 py-2.5">Facturas / Monto</th>
                                <th class="px-4 py-2.5">Destinatarios</th>
                                <th class="px-4 py-2.5">Fecha ejecución (RD)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($recentMonthlyDispatches as $log)
                                @php
                                    $statusTone = match($log->status) {
                                        'sent' => 'bg-emerald-100 text-emerald-800',
                                        'partial' => 'bg-amber-100 text-amber-800',
                                        'failed' => 'bg-red-100 text-red-800',
                                        default => 'bg-slate-100 text-slate-700',
                                    };
                                @endphp
                                <tr>
                                    <td class="px-4 py-2.5 font-mono font-black text-slate-900">{{ $log->period_month }}</td>
                                    <td class="px-4 py-2.5">
                                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-black {{ $statusTone }}">{{ $log->statusLabel() }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 font-semibold text-slate-700">
                                        {{ number_format($log->total_invoices) }} doc(s) · RD$ {{ number_format($log->total_amount, 2) }}
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-600">
                                        {{ implode(', ', (array) ($log->delivered_recipients_json ?: ($log->recipients_json ?: []))) ?: '—' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-500">
                                        {{ ($log->sent_at ?: $log->started_at ?: $log->created_at)?->timezone('America/Santo_Domingo')->format('d/m/Y H:i') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </section>

    {{-- Tabla de facturas del período con selección individual --}}
    <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 bg-slate-50 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-black text-slate-900">Facturas incluidas en el período</h2>
                <p class="text-xs text-slate-500">
                    @if($invoices->total() === 0)
                        No hay facturas que coincidan con el período y los filtros seleccionados.
                    @else
                        Mostrando {{ $invoices->firstItem() }}–{{ $invoices->lastItem() }} de {{ number_format($invoices->total()) }} factura(s). Marque casillas solo si desea descargar un subconjunto específico.
                    @endif
                </p>
            </div>
            @if($invoices->isNotEmpty())
                <span data-export-selection-badge class="w-fit rounded-full bg-blue-100 px-3 py-1 text-xs font-black text-blue-800">
                    Modo: Todas las del filtro ({{ number_format($summary['total_count']) }})
                </span>
            @endif
        </div>

        <div class="table-scroll">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="w-10 px-4 py-3">
                            <input type="checkbox" data-export-check-all aria-label="Seleccionar todas las facturas visibles" class="h-4 w-4 rounded accent-blue-600">
                        </th>
                        <th class="px-4 py-3">NCF / Fecha</th>
                        <th class="px-4 py-3">Venta / Pago</th>
                        <th class="px-4 py-3">Cliente / RNC</th>
                        <th class="px-4 py-3 text-right">Galones</th>
                        <th class="px-4 py-3 text-right">Subtotal / ITBIS</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($invoices as $inv)
                        @php
                            $isVoided = $inv->status === 'voided';
                            $pmKey = $inv->payment_condition === 'credit' ? 'credit' : strtolower((string) ($inv->sale?->payment_method ?: 'cash'));
                            $pmLabel = $paymentMethods[$pmKey] ?? strtoupper($pmKey);
                            $gallons = $inv->sale ? (float) $inv->sale->gallons : 0.0;
                        @endphp
                        <tr class="{{ $isVoided ? 'bg-red-50/30' : 'hover:bg-slate-50/70' }}">
                            <td class="px-4 py-3" data-label="Seleccionar">
                                <input type="checkbox" value="{{ $inv->id }}" data-export-row-check aria-label="Seleccionar factura {{ $inv->ncf }}" class="h-4 w-4 rounded accent-blue-600">
                            </td>
                            <td class="px-4 py-3" data-label="NCF / Fecha">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-slate-900 px-1.5 py-0.5 text-[10px] font-black text-white">{{ $inv->document_type }}</span>
                                    <span class="font-mono text-xs font-black text-slate-900">{{ $inv->ncf }}</span>
                                </div>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ $inv->issued_at?->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="px-4 py-3" data-label="Venta / Pago">
                                <span class="font-bold text-slate-800">{{ $inv->sale?->sale_number ?: 'Directa / Admin' }}</span>
                                <span class="block text-xs text-slate-500">{{ $pmLabel }}@if($inv->station?->name && $stations->count() > 1) · {{ $inv->station->name }}@endif</span>
                            </td>
                            <td class="px-4 py-3" data-label="Cliente / RNC">
                                <span class="font-semibold text-slate-900">{{ $inv->customer_name ?: 'Consumidor final' }}</span>
                                <span class="block text-xs text-slate-500">{{ $inv->customer_tax_id ?: 'Sin RNC/Cédula' }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-slate-700" data-label="Galones">
                                {{ $gallons > 0 ? number_format($gallons, 4) : '—' }}
                            </td>
                            <td class="px-4 py-3 text-right text-xs text-slate-600" data-label="Subtotal / ITBIS">
                                <span>RD$ {{ number_format((float) $inv->subtotal, 2) }}</span>
                                <span class="block text-slate-400">ITBIS: RD$ {{ number_format((float) $inv->tax, 2) }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-black {{ $isVoided ? 'text-red-700 line-through' : 'text-slate-950' }}" data-label="Total">
                                RD$ {{ number_format((float) $inv->total, 2) }}
                            </td>
                            <td class="px-4 py-3" data-label="Estado">
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $isVoided ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                                    {{ $isVoided ? 'Anulada' : 'Emitida' }}
                                </span>
                                @if($inv->ecfDocument)
                                    <span class="mt-1 block text-[11px] font-semibold text-slate-500">{{ $inv->ecfDocument->statusLabel() }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right" data-label="Acciones">
                                <div class="inline-flex items-center gap-1.5">
                                    @if(auth()->user()->can('sales.view') || auth()->user()->can('invoice_control.view') || auth()->user()->can('reports.view'))
                                        <a href="{{ route('invoices.pdf', $inv) }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-50">PDF</a>
                                    @endif
                                    @if($inv->sale && auth()->user()->can('sales.view'))
                                        <a href="{{ route('sales.show', $inv->sale) }}" class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700 hover:bg-blue-100">Ver</a>
                                    @elseif(auth()->user()->can('invoice_control.view'))
                                        <a href="{{ route('invoices.print', $inv) }}" class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700 hover:bg-blue-100">RI</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center">
                                <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400">
                                    <x-icon name="download" class="h-6 w-6"/>
                                </div>
                                <p class="mt-3 text-base font-black text-slate-700">No se encontraron facturas</p>
                                <p class="mt-1 text-xs text-slate-500">Pruebe ampliando el rango de fechas o limpiando los filtros aplicados.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($invoices->hasPages())
            <div class="border-t border-slate-100 px-6 py-4">
                {{ $invoices->links() }}
            </div>
        @endif
    </section>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    window.addEventListener('load', () => {
        setTimeout(() => {
            const page = document.querySelector('[data-invoice-export-page]');
            if (!page || page.dataset.invoiceExportsBound === '1') return;
            const progressWrap = page.querySelector('[data-export-progress]');
            const msgEl = page.querySelector('[data-export-msg]');
            if (progressWrap && msgEl) {
                progressWrap.classList.remove('hidden');
                progressWrap.classList.add('border-amber-300', 'bg-amber-50');
                msgEl.textContent = 'El módulo interactivo de exportación no terminó de cargar. Recargue la página o verifique su conexión antes de exportar.';
                msgEl.className = 'font-bold text-amber-800';
            }
        }, 1200);
    });
})();
</script>
@endsection
