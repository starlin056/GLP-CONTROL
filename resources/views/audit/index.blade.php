@extends('layouts.app')

@section('title', 'Auditoría · GLP Control')
@section('heading', 'Auditoría de la empresa')

@section('content')
@php
    $selectedModule = request('module');
    $selectedAction = request('action');
    $hasFilters = filled($selectedModule) || filled($selectedAction);
    $activeFilters = [
        ['label' => 'Módulo', 'value' => filled($selectedModule) ? ucfirst((string) $selectedModule) : null],
        ['label' => 'Acción', 'value' => filled($selectedAction) ? str_replace('_', ' ', ucfirst((string) $selectedAction)) : null],
    ];
    $resultsSummary = $logs->total() === 0
        ? '0 eventos encontrados'
        : 'Mostrando '.$logs->firstItem().'–'.$logs->lastItem().' de '.number_format($logs->total()).' '.($logs->total() === 1 ? 'evento' : 'eventos');
@endphp

<x-page-header
    eyebrow="Trazabilidad y control"
    title="Registro de actividad"
    description="Historial protegido e inmutable de acciones sensibles realizadas en la empresa."
>
    <x-slot:meta>
        <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-bold text-slate-700">
            <span class="h-1.5 w-1.5 rounded-full bg-blue-600" aria-hidden="true"></span>
            Alcance: Empresa completa
        </span>
        <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
            {{ number_format($logs->total()) }} {{ $logs->total() === 1 ? 'registro' : 'registros' }}
        </span>
    </x-slot:meta>
</x-page-header>

<x-filter-bar
    :action="route('audit.index')"
    :reset-url="route('audit.index')"
    :active-filters="$activeFilters"
    :summary="$resultsSummary"
    aria-label="Filtrar registro de actividad de la empresa"
>
    <div class="min-w-0">
        <label for="audit-module" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">
            Módulo
        </label>
        <select
            id="audit-module"
            name="module"
            class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium text-slate-900 shadow-xs transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
        >
            <option value="">Todos los módulos</option>
            @foreach($modules as $module)
                <option value="{{ $module }}" @selected($selectedModule === $module)>{{ ucfirst($module) }}</option>
            @endforeach
        </select>
    </div>

    <div class="min-w-0">
        <label for="audit-action" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600">
            Acción
        </label>
        <select
            id="audit-action"
            name="action"
            class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium text-slate-900 shadow-xs transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
        >
            <option value="">Todas las acciones</option>
            @foreach($actions as $action)
                <option value="{{ $action }}" @selected($selectedAction === $action)>{{ str_replace('_', ' ', ucfirst($action)) }}</option>
            @endforeach
        </select>
    </div>
</x-filter-bar>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-label="Listado de eventos de auditoría">
    @if($logs->isEmpty())
        <div class="px-6 py-14 text-center">
            <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-500">
                <x-icon name="audit" class="h-6 w-6" />
            </div>
            <p class="mt-4 text-base font-black text-slate-800">
                {{ $hasFilters ? 'No hay eventos que coincidan con los filtros' : 'Aún no hay movimientos auditados' }}
            </p>
            <p class="mt-1 text-sm text-slate-500">
                {{ $hasFilters ? 'Pruebe cambiando el módulo o la acción seleccionada.' : 'Las acciones sensibles realizadas en la empresa aparecerán aquí automáticamente.' }}
            </p>
            @if($hasFilters)
                <a href="{{ route('audit.index') }}" class="mt-5 inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
                    Ver todos los eventos
                </a>
            @endif
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full" data-responsive-table>
                <thead class="border-b border-slate-200 bg-slate-50">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">Fecha y usuario</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">Módulo</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">Acción</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">Detalle</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($logs as $log)
                        @php
                            $metadata = is_array($log->metadata) ? $log->metadata : [];
                            $summaryText = $log->metadataSummary();
                            $actionLabel = str_replace('_', ' ', ucfirst((string) $log->action));
                            $moduleLabel = ucfirst((string) $log->module);
                        @endphp
                        <tr class="align-top transition hover:bg-slate-50/70">
                            <td class="px-5 py-4 text-sm" data-label="Fecha y usuario">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900">{{ $log->user?->name ?? 'Sistema' }}</p>
                                    <p class="mt-0.5 whitespace-nowrap text-xs text-slate-500">
                                        {{ $log->created_at?->format('d/m/Y H:i:s') ?? '—' }}
                                    </p>
                                    @if($log->station)
                                        <p class="mt-0.5 text-[11px] font-medium text-slate-500">{{ $log->station->name }}</p>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-4" data-label="Módulo">
                                <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700">
                                    {{ $moduleLabel }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-sm font-semibold text-slate-800" data-label="Acción">
                                {{ $actionLabel }}
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-600" data-label="Detalle">
                                @if($metadata !== [])
                                    <details class="group w-full min-w-0 text-left sm:max-w-md">
                                        <summary class="inline-flex min-h-9 cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-left text-xs font-bold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                                            <span class="max-w-[14rem] truncate sm:max-w-[18rem]">{{ \Illuminate\Support\Str::limit($summaryText, 72) }}</span>
                                            <span class="shrink-0 text-[10px] font-black uppercase tracking-wide text-blue-700 group-open:hidden">Ver</span>
                                            <span class="hidden shrink-0 text-[10px] font-black uppercase tracking-wide text-blue-700 group-open:inline">Ocultar</span>
                                        </summary>
                                        <dl class="mt-2 space-y-1.5 rounded-xl border border-slate-200 bg-slate-50/90 p-3 text-left text-xs text-slate-700">
                                            @foreach($metadata as $key => $value)
                                                @php
                                                    if (is_array($value)) {
                                                        $formattedValue = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '—';
                                                    } elseif (is_bool($value)) {
                                                        $formattedValue = $value ? 'sí' : 'no';
                                                    } elseif ($value === null) {
                                                        $formattedValue = '—';
                                                    } else {
                                                        $formattedValue = (string) $value;
                                                    }
                                                @endphp
                                                <div class="border-b border-slate-200/70 pb-1.5 last:border-b-0 last:pb-0">
                                                    <dt class="font-bold text-slate-500">{{ $key }}</dt>
                                                    <dd class="mt-0.5 break-all font-mono text-[11px] text-slate-800">{{ $formattedValue }}</dd>
                                                </div>
                                            @endforeach
                                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-200 pt-2 text-[11px] text-slate-500">
                                                <span><strong class="text-slate-700">IP:</strong> <span class="font-mono">{{ $log->ip_address ?: 'local' }}</span></span>
                                                @if($log->station)
                                                    <span><strong class="text-slate-700">Estación:</strong> {{ $log->station->name }}</span>
                                                @endif
                                            </div>
                                        </dl>
                                    </details>
                                @else
                                    <span class="text-slate-400">Sin detalle adicional</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 font-mono text-xs text-slate-500" data-label="IP">
                                {{ $log->ip_address ?: 'local' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="flex flex-col gap-3 border-t border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs font-medium text-slate-500">{{ $resultsSummary }}</p>
            @if($logs->hasPages())
                <div>{{ $logs->links() }}</div>
            @endif
        </div>
    @endif
</section>
@endsection
