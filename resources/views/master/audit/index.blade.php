@extends('layouts.master')

@section('title', 'Auditoría global · Master')
@section('heading', 'Registro de Auditoría Global')

@section('content')
@php
    $selectedCompany = $companies->firstWhere('id', (int) request('company_id'));
    $activeFilters = [
        ['label' => 'Búsqueda', 'value' => request('q')],
        ['label' => 'Empresa', 'value' => $selectedCompany ? ($selectedCompany->trade_name ?: $selectedCompany->legal_name) : null],
        ['label' => 'Módulo', 'value' => request('module') ? ucfirst((string) request('module')) : null],
        ['label' => 'Acción', 'value' => request('action') ? str_replace('_', ' ', ucfirst((string) request('action'))) : null],
    ];
    $resultsSummary = $logs->total() === 0
        ? '0 eventos encontrados'
        : 'Mostrando '.$logs->firstItem().'–'.$logs->lastItem().' de '.number_format($logs->total()).' eventos globales';
@endphp

<x-page-header
    eyebrow="Trazabilidad y seguridad global"
    title="Bitácora de eventos del sistema"
    description="Historial inmutable multi-empresa de operaciones sensibles realizadas por administradores y operadores."
    heading-level="h2"
/>

<x-filter-bar
    :action="route('master.audit.index')"
    :reset-url="route('master.audit.index')"
    :active-filters="$activeFilters"
    :summary="$resultsSummary"
    submit-label="Filtrar"
    aria-label="Filtrar auditoría global"
>
    <div class="min-w-0">
        <label for="master-audit-q" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">Búsqueda</label>
        <input id="master-audit-q" type="search" name="q" value="{{ request('q') }}" placeholder="Usuario, módulo o acción" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
    </div>
    <div class="min-w-0">
        <label for="master-audit-company" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">Empresa</label>
        <select id="master-audit-company" name="company_id" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <option value="">Todas las empresas</option>
            @foreach ($companies as $company)
                <option value="{{ $company->id }}" @selected((string) request('company_id') === (string) $company->id)>{{ $company->trade_name ?: $company->legal_name }}</option>
            @endforeach
        </select>
    </div>
    <div class="min-w-0">
        <label for="master-audit-module" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">Módulo</label>
        <select id="master-audit-module" name="module" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <option value="">Todos los módulos</option>
            @foreach ($modules as $module)
                <option value="{{ $module }}" @selected(request('module') === $module)>{{ ucfirst($module) }}</option>
            @endforeach
        </select>
    </div>
    <div class="min-w-0">
        <label for="master-audit-action" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">Acción</label>
        <select id="master-audit-action" name="action" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <option value="">Todas las acciones</option>
            @foreach ($actions as $action)
                <option value="{{ $action }}" @selected(request('action') === $action)>{{ str_replace('_', ' ', ucfirst($action)) }}</option>
            @endforeach
        </select>
    </div>
</x-filter-bar>

<section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    @if($logs->isEmpty())
        <div class="px-6 py-14 text-center text-slate-500">
            <p class="font-bold text-slate-700">Aún no hay actividad auditada con estos parámetros.</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="border-b border-slate-200 bg-slate-50/80 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-bold">Fecha / Usuario</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Empresa</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Módulo</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Acción</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">Detalle</th>
                        <th scope="col" class="px-5 py-3.5 font-bold">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($logs as $log)
                        @php($metadata = is_array($log->metadata) ? $log->metadata : [])
                        <tr class="align-top transition hover:bg-slate-50/70">
                            <td class="px-5 py-4" data-label="Fecha / Usuario">
                                <p class="font-bold text-slate-900">{{ $log->user?->name ?? 'Sistema' }}</p>
                                <p class="whitespace-nowrap text-xs text-slate-500">{{ $log->created_at?->format('d/m/Y H:i:s') }}</p>
                            </td>
                            <td class="px-5 py-4 font-semibold text-slate-900" data-label="Empresa">
                                {{ $log->company?->trade_name ?: $log->company?->legal_name ?: 'Global SaaS' }}
                            </td>
                            <td class="px-5 py-4" data-label="Módulo">
                                <span class="inline-flex items-center rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700">
                                    {{ ucfirst($log->module) }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-xs font-semibold text-slate-700" data-label="Acción">
                                {{ str_replace('_', ' ', ucfirst($log->action)) }}
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-600" data-label="Detalle">
                                @if($metadata !== [])
                                    <details class="group w-full min-w-0 text-left sm:max-w-sm">
                                        <summary class="inline-flex min-h-9 cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-bold text-slate-700 hover:border-blue-300 hover:bg-blue-50">
                                            <span class="max-w-[12rem] truncate">{{ \Illuminate\Support\Str::limit($log->metadataSummary(), 56) }}</span>
                                            <span class="text-[10px] font-black uppercase text-blue-700 group-open:hidden">Ver</span>
                                            <span class="hidden text-[10px] font-black uppercase text-blue-700 group-open:inline">Ocultar</span>
                                        </summary>
                                        <pre class="mt-2 max-w-full overflow-x-auto whitespace-pre-wrap break-all rounded-xl border border-slate-200 bg-slate-50 p-2.5 font-mono text-[11px] text-slate-700">{{ json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 font-mono text-xs text-slate-500" data-label="IP">
                                {{ $log->ip_address ?: '127.0.0.1' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 p-4">{{ $logs->links() }}</div>
    @endif
</section>
@endsection
