@extends('layouts.master')

@section('title', 'Auditoría global · Master')
@section('heading', 'Registro de Auditoría Global')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Trazabilidad y Seguridad</p>
            <h2 class="mt-1 text-2xl font-black text-slate-900">Bitácora de Eventos del Sistema</h2>
            <p class="mt-1 text-xs text-slate-500">Historial inmutable de operaciones sensibles realizadas por administradores y operadores.</p>
        </div>
    </div>

    {{-- Filtros de Auditoría --}}
    <form class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs md:grid-cols-5">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Usuario, módulo o acción" class="rounded-xl border border-slate-300 bg-slate-50/50 px-3 py-2.5 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none">
        <select name="company_id" class="rounded-xl border border-slate-300 bg-slate-50/50 py-2.5 px-3 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none">
            <option value="">Todas las empresas</option>
            @foreach ($companies as $company)
                <option value="{{ $company->id }}" @selected((string) request('company_id') === (string) $company->id)>{{ $company->trade_name ?: $company->legal_name }}</option>
            @endforeach
        </select>
        <select name="module" class="rounded-xl border border-slate-300 bg-slate-50/50 py-2.5 px-3 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none">
            <option value="">Todos los módulos</option>
            @foreach ($modules as $module)
                <option value="{{ $module }}" @selected(request('module') === $module)>{{ ucfirst($module) }}</option>
            @endforeach
        </select>
        <select name="action" class="rounded-xl border border-slate-300 bg-slate-50/50 py-2.5 px-3 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none">
            <option value="">Todas las acciones</option>
            @foreach ($actions as $action)
                <option value="{{ $action }}" @selected(request('action') === $action)>{{ str_replace('_', ' ', ucfirst($action)) }}</option>
            @endforeach
        </select>
        <div class="flex items-center gap-2">
            <button class="flex-1 rounded-xl bg-slate-900 py-2.5 px-4 text-xs font-bold text-white hover:bg-slate-800 transition">
                Filtrar Registros
            </button>
            @if(request('company_id') || request('module') || request('action') || request('q'))
                <a href="{{ route('master.audit.index') }}" class="rounded-xl border border-slate-300 py-2.5 px-3 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                    Limpiar
                </a>
            @endif
        </div>
    </form>

    {{-- Tabla de Auditoría --}}
    <section class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="overflow-x-auto scrollbar-thin">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50/80 text-left text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-4 font-bold min-w-[170px]">Fecha / Hora</th>
                        <th class="px-6 py-4 font-bold min-w-[200px]">Empresa</th>
                        <th class="px-6 py-4 font-bold min-w-[160px]">Usuario</th>
                        <th class="px-6 py-4 font-bold min-w-[140px]">Módulo</th>
                        <th class="px-6 py-4 font-bold min-w-[180px]">Acción</th>
                        <th class="px-6 py-4 font-bold min-w-[130px]">Dirección IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="whitespace-nowrap px-6 py-4 text-xs font-semibold text-slate-700">
                                {{ $log->created_at?->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="px-6 py-4 font-semibold text-slate-900">
                                {{ $log->company?->trade_name ?: $log->company?->legal_name ?: 'Global SaaS' }}
                            </td>
                            <td class="px-6 py-4 text-slate-800 font-medium">
                                {{ $log->user?->name ?? 'Sistema' }}
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center rounded-lg bg-blue-50 border border-blue-200 px-2.5 py-1 text-xs font-bold text-blue-700">
                                    {{ ucfirst($log->module) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-xs font-semibold text-slate-700">
                                {{ str_replace('_', ' ', ucfirst($log->action)) }}
                            </td>
                            <td class="px-6 py-4 font-mono text-xs text-slate-500">
                                {{ $log->ip_address ?: '127.0.0.1' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center text-slate-500">
                                Aún no hay actividad auditada con estos parámetros.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 p-4">{{ $logs->links() }}</div>
    </section>
</div>
@endsection
