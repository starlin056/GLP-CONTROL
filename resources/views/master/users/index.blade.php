@extends('layouts.master')

@section('title', 'Usuarios · Master')
@section('heading', 'Directorio de Usuarios de Empresas')

@section('content')
<div class="space-y-6">
    {{-- Formulario para crear y asignar nuevo usuario --}}
    <details class="rounded-3xl border border-blue-200 bg-white shadow-sm overflow-hidden" {{ $errors->any() ? 'open' : '' }}>
        <summary class="cursor-pointer p-5 font-black text-blue-700 hover:bg-blue-50/50 flex items-center justify-between transition">
            <span class="flex items-center gap-2">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700 text-sm font-black">+</span>
                <span>Crear Usuario y Asignar Asiento</span>
            </span>
            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Alta rápida</span>
        </summary>
        <form method="post" action="{{ route('master.users.store') }}" class="grid gap-5 border-t border-slate-100 p-6 sm:grid-cols-2 lg:grid-cols-3 bg-slate-50/30">
            @csrf
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Empresa</span>
                <select name="company_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->trade_name ?: $company->legal_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Estación Asignada</span>
                <select name="station_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    @foreach ($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->company->trade_name ?: $station->company->legal_name }} · {{ $station->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Rol de Seguridad</span>
                <select name="role_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}">{{ $role->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre Completo</span>
                <input name="name" value="{{ old('name') }}" placeholder="Ej. Roberto Gómez" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Correo Electrónico</span>
                <input type="email" name="email" value="{{ old('email') }}" placeholder="usuario@empresa.com" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <div class="flex items-end">
                <button class="w-full rounded-xl bg-blue-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-blue-700 transition shadow-xs">
                    Crear y Asignar Usuario
                </button>
            </div>
        </form>
    </details>

    <form method="get" class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs sm:flex-row sm:items-center">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo" class="w-full rounded-xl border border-slate-300 bg-slate-50/50 px-3 py-2.5 text-xs font-semibold text-slate-900 sm:max-w-xs">
        <select name="company_id" class="rounded-xl border border-slate-300 bg-slate-50/50 px-3 py-2.5 text-xs font-semibold text-slate-900">
            <option value="">Todas las empresas</option>
            @foreach ($companies as $company)
                <option value="{{ $company->id }}" @selected((string) request('company_id') === (string) $company->id)>{{ $company->trade_name ?: $company->legal_name }}</option>
            @endforeach
        </select>
        <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-xs font-bold text-white">Filtrar</button>
        @if(request('q') || request('company_id'))
            <a href="{{ route('master.users.index') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-center text-xs font-bold text-slate-600">Limpiar</a>
        @endif
    </form>

    {{-- Tabla de usuarios registrados --}}
    <section class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-slate-100 p-6 flex items-center justify-between">
            <div>
                <h2 class="text-lg font-black text-slate-900">Usuarios Registrados en Plataforma</h2>
                <p class="text-xs text-slate-500">Listado general de operadores, administradores y personal por estación</p>
            </div>
            <span class="text-xs font-bold text-slate-500">{{ $users->total() }} usuarios</span>
        </div>

        <div class="overflow-x-auto scrollbar-thin">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50/80 text-left text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-4 font-bold min-w-[200px]">Usuario</th>
                        <th class="px-6 py-4 font-bold min-w-[180px]">Empresa</th>
                        <th class="px-6 py-4 font-bold min-w-[160px]">Estación</th>
                        <th class="px-6 py-4 font-bold min-w-[140px]">Rol</th>
                        <th class="px-6 py-4 font-bold min-w-[130px]">Estado</th>
                        <th class="px-6 py-4 font-bold text-right min-w-[220px]">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $user)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-6 py-4.5">
                                <b class="block text-slate-900 text-sm font-bold">{{ $user->name }}</b>
                                <span class="text-xs text-slate-500 font-medium">{{ $user->email }}</span>
                            </td>
                            <td class="px-6 py-4.5 font-semibold text-slate-800">
                                {{ $user->company?->trade_name ?: $user->company?->legal_name }}
                            </td>
                            <td class="px-6 py-4.5 text-xs font-semibold text-slate-600">
                                {{ $user->station?->name ?? 'Sin asignar' }}
                            </td>
                            <td class="px-6 py-4.5">
                                <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-800">
                                    {{ $user->role_label }}
                                </span>
                            </td>
                            <td class="px-6 py-4.5 whitespace-nowrap">
                                @if($user->active)
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Activo
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                        <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Inactivo
                                    </span>
                                @endif
                                @if ($user->must_change_password)
                                    <span class="block mt-1 text-[11px] font-bold text-amber-600">Cambio requerido</span>
                                @endif
                            </td>
                            <td class="px-6 py-4.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <details class="relative text-left">
                                        <summary class="cursor-pointer list-none rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition shadow-2xs">
                                            Editar ▾
                                        </summary>
                                        <form method="post" action="{{ route('master.users.update', $user) }}" class="absolute right-0 z-30 mt-2 w-80 space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="company_id" value="{{ $user->company_id }}">
                                            <p class="text-xs font-black uppercase text-slate-400 border-b border-slate-100 pb-2">Editar: {{ $user->name }}</p>
                                            <label class="block">
                                                <span class="text-[11px] font-bold text-slate-600">Nombre</span>
                                                <input name="name" value="{{ $user->name }}" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                            </label>
                                            <label class="block">
                                                <span class="text-[11px] font-bold text-slate-600">Correo</span>
                                                <input type="email" name="email" value="{{ $user->email }}" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                            </label>
                                            <label class="block">
                                                <span class="text-[11px] font-bold text-slate-600">Estación</span>
                                                <select name="station_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                                    @foreach ($stations->where('company_id', $user->company_id) as $station)
                                                        <option value="{{ $station->id }}" @selected($station->id === $user->station_id)>{{ $station->name }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label class="block">
                                                <span class="text-[11px] font-bold text-slate-600">Rol</span>
                                                <select name="role_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                                                    @foreach ($roles as $role)
                                                        <option value="{{ $role->id }}" @selected($role->id === $user->role_id)>{{ $role->name }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <button class="w-full rounded-xl bg-blue-600 py-2 text-xs font-bold text-white hover:bg-blue-700 transition">
                                                Guardar Cambios
                                            </button>
                                        </form>
                                    </details>

                                    <form method="post" action="{{ route('master.users.toggle', $user) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold {{ $user->active ? 'text-amber-700 hover:bg-amber-50' : 'text-emerald-700 hover:bg-emerald-50' }} transition shadow-2xs">
                                            {{ $user->active ? 'Desactivar' : 'Activar' }}
                                        </button>
                                    </form>

                                    <form method="post" action="{{ route('master.users.reset-password', $user) }}" class="inline">
                                        @csrf
                                        <button class="rounded-xl border border-blue-200 bg-blue-50/50 px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-100 transition shadow-2xs">
                                            Nueva clave
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                                No hay usuarios registrados actualmente.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 p-4">{{ $users->links() }}</div>
    </section>
</div>
@endsection
