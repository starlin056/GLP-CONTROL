@extends('layouts.master')

@section('title', 'Auditoría global · Master')
@section('heading', 'Auditoría global')

@section('content')
    <form class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-4">
        <select name="company_id">
            <option value="">Todas las empresas</option>
            @foreach ($companies as $company)
                <option value="{{ $company->id }}" @selected((string) request('company_id') === (string) $company->id)>{{ $company->trade_name ?: $company->legal_name }}</option>
            @endforeach
        </select>
        <select name="module">
            <option value="">Todos los módulos</option>
            @foreach ($modules as $module)
                <option value="{{ $module }}" @selected(request('module') === $module)>{{ ucfirst($module) }}</option>
            @endforeach
        </select>
        <select name="action">
            <option value="">Todas las acciones</option>
            @foreach ($actions as $action)
                <option value="{{ $action }}" @selected(request('action') === $action)>{{ str_replace('_', ' ', ucfirst($action)) }}</option>
            @endforeach
        </select>
        <button class="rounded-xl bg-slate-900 px-4 py-2 font-bold text-white">Filtrar registros</button>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Fecha</th>
                        <th class="px-5 py-3">Empresa</th>
                        <th class="px-5 py-3">Usuario</th>
                        <th class="px-5 py-3">Módulo</th>
                        <th class="px-5 py-3">Acción</th>
                        <th class="px-5 py-3">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td class="px-5 py-4">{{ $log->company?->trade_name ?: $log->company?->legal_name ?: 'Global' }}</td>
                            <td class="px-5 py-4">{{ $log->user?->name ?? 'Sistema' }}</td>
                            <td class="px-5 py-4 font-bold text-blue-700">{{ ucfirst($log->module) }}</td>
                            <td class="px-5 py-4">{{ str_replace('_', ' ', ucfirst($log->action)) }}</td>
                            <td class="px-5 py-4 font-mono text-xs text-slate-500">{{ $log->ip_address ?: 'local' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-14 text-center text-slate-500">Aún no hay actividad auditada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 p-5">{{ $logs->links() }}</div>
    </section>
@endsection
