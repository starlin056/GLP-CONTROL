@extends('layouts.master')
@section('title', 'Empresas · Master')
@section('heading', 'Empresas y Estaciones')

@section('content')
<div class="space-y-6">
    <details class="rounded-3xl border border-blue-200 bg-white shadow-sm overflow-hidden" {{ $errors->any() ? 'open':'' }}>
        <summary class="cursor-pointer p-5 font-black text-blue-700 hover:bg-blue-50/50 flex items-center justify-between transition">
            <span class="flex items-center gap-2">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700 text-sm font-black">+</span>
                <span>Crear Empresa, Licencia y Administrador</span>
            </span>
            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Alta rápida</span>
        </summary>
        <form method="post" action="{{ route('master.companies.store') }}" data-license-term class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-2 xl:grid-cols-3 bg-slate-50/30">
            @csrf
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Razón social</span>
                <input name="legal_name" value="{{ old('legal_name') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre comercial</span>
                <input name="trade_name" value="{{ old('trade_name') }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Identificación fiscal (RNC)</span>
                <input name="tax_id" value="{{ old('tax_id') }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre de estación</span>
                <input name="station_name" value="{{ old('station_name','Estación principal') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Código de estación</span>
                <input name="station_code" value="{{ old('station_code','EST-01') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Zona horaria</span>
                <input name="station_timezone" value="{{ old('station_timezone',config('app.timezone')) }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block md:col-span-2 xl:col-span-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Plan comercial</span>
                <select name="commercial_plan_id" data-term-plan class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    <option value="">Sin plan del catálogo</option>
                    @foreach($plans as $plan)
                        <option value="{{ $plan->id }}" data-monthly-days="{{ $plan->monthlyDays() }}" data-users="{{ $plan->max_users }}" @selected(old('commercial_plan_id') == $plan->id)>{{ $plan->name }} · RD$ {{ number_format((float) $plan->price, 2) }}/mes · RD$ {{ number_format($plan->listedAnnualPrice(), 2) }}/año</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Cobro</span>
                <select name="billing_cycle" data-term-cycle class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    <option value="monthly" @selected(old('billing_cycle', 'monthly') === 'monthly')>Mensual</option>
                    <option value="annual" @selected(old('billing_cycle') === 'annual')>Anual</option>
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre de licencia</span>
                <input name="license_name" data-term-name value="{{ old('license_name','Licencia comercial mensual') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Fecha de inicio</span>
                <input type="datetime-local" name="starts_at" data-term-start value="{{ old('starts_at',now()->format('Y-m-d\TH:i')) }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Fecha de vencimiento</span>
                <input type="datetime-local" name="ends_at" data-term-end value="{{ old('ends_at',now()->addDays(30)->format('Y-m-d\TH:i')) }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Límite de usuarios</span>
                <input type="number" min="1" name="max_users" data-term-users value="{{ old('max_users',5) }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre del administrador</span>
                <input name="admin_name" value="{{ old('admin_name') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Correo del administrador</span>
                <input type="email" name="admin_email" value="{{ old('admin_email') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block md:col-span-2 xl:col-span-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Rol inicial</span>
                <select name="admin_role_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    @foreach($adminRoles as $role)
                        <option value="{{ $role->id }}">{{ $role->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="md:col-span-2 xl:col-span-3">
                <button class="rounded-xl bg-blue-600 px-6 py-3 text-sm font-bold text-white hover:bg-blue-700 transition shadow-xs">
                    Crear Empresa y Credenciales
                </button>
            </div>
        </form>
    </details>

    <section class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-slate-100 p-6 flex items-center justify-between">
            <div>
                <h2 class="text-lg font-black text-slate-900">Empresas Registradas</h2>
                <p class="text-xs text-slate-500">Listado general de estaciones y estado de acceso SaaS</p>
            </div>
            <span class="text-xs font-bold text-slate-500">{{ $companies->total() }} registradas</span>
        </div>

        <div class="overflow-x-auto scrollbar-thin">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50/80 text-left text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-4 font-bold min-w-[220px]">Empresa / RNC</th>
                        <th class="px-6 py-4 font-bold min-w-[120px]">Estaciones</th>
                        <th class="px-6 py-4 font-bold min-w-[120px]">Usuarios</th>
                        <th class="px-6 py-4 font-bold min-w-[180px]">Última Licencia</th>
                        <th class="px-6 py-4 font-bold min-w-[120px]">Estado</th>
                        <th class="px-6 py-4 font-bold text-right min-w-[120px]">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($companies as $company)
                        @php($license = $company->licenses->first())
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-6 py-4">
                                <a href="{{ route('master.companies.show', $company) }}" class="block text-slate-900 font-bold hover:text-blue-700">{{ $company->trade_name ?: $company->legal_name }}</a>
                                <span class="text-xs text-slate-500">RNC: {{ $company->tax_id ?: 'S/D' }}</span>
                            </td>
                            <td class="px-6 py-4 font-semibold text-slate-700">{{ $company->stations_count }}</td>
                            <td class="px-6 py-4 font-semibold text-slate-700">{{ $company->users_count }}</td>
                            <td class="px-6 py-4">
                                <span class="font-bold text-slate-800">{{ $license?->name ?? 'Sin licencia' }}</span>
                                <span class="block text-xs text-slate-500">{{ $license?->ends_at?->format('d/m/Y') ?? 'N/A' }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-black {{ $company->active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $company->active ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                                    {{ $company->active ? 'Activa' : 'Suspendida' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <a href="{{ route('master.companies.show', $company) }}?tab=license" class="mr-2 inline-flex rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-100">Cambiar licencia</a>
                                <form method="post" action="{{ route('master.companies.toggle', $company) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <button class="rounded-xl border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition shadow-2xs">
                                        {{ $company->active ? 'Suspender' : 'Activar' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="border-t border-slate-100 p-4">
            {{ $companies->links() }}
        </div>
    </section>
</div>
@endsection
