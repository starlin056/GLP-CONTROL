@extends('layouts.master')

@section('title', 'Roles y permisos · Master')
@section('heading', 'Gestión Global de Roles')

@section('content')
    @php
        $activeRoles = $roles->where('active', true)->count();
        $inactiveRoles = $roles->count() - $activeRoles;
        $permissionTotal = $modules->sum(fn ($module) => $module->permissions->count());
    @endphp

    <div class="space-y-7">
        {{-- Encabezado ejecutivo y alta rápida --}}
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-5">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Seguridad y Acceso</p>
                <h2 class="mt-1 text-2xl font-black text-slate-900">Permisos por Responsabilidad</h2>
                <p class="mt-1 text-xs text-slate-500 max-w-2xl">
                    Controle qué módulos y acciones puede utilizar cada rol. Los cambios se aplican a todas las empresas. El usuario Master siempre conserva el acceso total e irrestricto.
                </p>
            </div>
            
            {{-- Tarjetas de métricas premium --}}
            <div class="flex flex-wrap gap-3">
                <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
                    <div class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total de Roles</p>
                        <p class="text-xl font-black text-slate-900">{{ $roles->count() }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-3 shadow-sm">
                    <div class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-100 text-emerald-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-600">Activos</p>
                        <p class="text-xl font-black text-emerald-700">{{ $activeRoles }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 shadow-sm">
                    <div class="grid h-10 w-10 place-items-center rounded-xl bg-amber-100 text-amber-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-amber-600">Inactivos</p>
                        <p class="text-xl font-black text-amber-700">{{ $inactiveRoles }}</p>
                    </div>
                </div>
            </div>
        </div>

        @if($inactiveRoles > 0)
            <div class="rounded-xl border border-amber-200 bg-amber-50/50 p-4 text-xs font-semibold leading-5 text-amber-800 shadow-sm flex gap-3 items-start">
                <span class="text-amber-500 mt-0.5">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </span>
                <span>
                    <b>Aviso importante:</b> Hay roles inactivos. Al desactivar un rol, sus usuarios pierden el acceso inmediatamente y se cierran sus sesiones. Los roles base pueden ser desactivados, pero no eliminados del sistema.
                </span>
            </div>
        @endif

        {{-- Formulario de creación de rol --}}
        <details class="rounded-3xl border border-blue-200 bg-white shadow-sm overflow-hidden" {{ $errors->any() ? 'open' : '' }}>
            <summary class="cursor-pointer p-5 font-black text-blue-700 hover:bg-blue-50/50 flex items-center justify-between transition">
                <span class="flex items-center gap-2">
                    <span class="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700 text-sm font-black">+</span>
                    <span>Crear Nuevo Rol Personalizado</span>
                </span>
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Desplegar formulario</span>
            </summary>
            
            <form method="post" action="{{ route('master.roles.store') }}" class="border-t border-slate-100 bg-slate-50/30 p-6">
                @csrf
                <div class="grid gap-5 md:grid-cols-2">
                    <label class="block">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Nombre del rol</span>
                        <input name="name" value="{{ old('name') }}" placeholder="Ej. Encargado de estación" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    </label>
                    <label class="block">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Descripción</span>
                        <input name="description" value="{{ old('description') }}" placeholder="Responsabilidades principales del rol..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    </label>
                </div>

                <div class="mt-8 mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 pb-3">
                    <div>
                        <h3 class="font-black text-slate-900">Asignación de Permisos</h3>
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">{{ $permissionTotal }} permisos disponibles en {{ $modules->count() }} módulos.</p>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" data-permission-select-all="new-role-permissions" class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-2 text-xs font-bold text-blue-700 hover:bg-blue-100 transition">Seleccionar todos</button>
                        <button type="button" data-permission-clear="new-role-permissions" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">Limpiar campos</button>
                    </div>
                </div>

                @include('master.roles.permissions', ['scope' => 'new-role-permissions', 'selectedIds' => old('permissions', [])])

                <div class="mt-6 flex justify-end">
                    <button class="rounded-xl bg-blue-600 px-6 py-3 text-sm font-bold text-white shadow-sm hover:bg-blue-700 transition">
                        Guardar y Crear Rol
                    </button>
                </div>
            </form>
        </details>

        {{-- Lista de Roles --}}
        <div class="grid gap-6">
            @foreach ($roles as $role)
                <article class="overflow-hidden rounded-3xl border {{ $role->active ? 'border-slate-200 bg-white' : 'border-amber-200 bg-amber-50/30' }} shadow-sm transition hover:shadow-md">
                    <header class="flex flex-col gap-5 border-b border-slate-100 p-6 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex items-center gap-4 min-w-0">
                            <div class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl {{ $role->active ? 'bg-gradient-to-br from-blue-50 to-blue-100 text-blue-600' : 'bg-slate-100 text-slate-400' }} text-xl font-black shadow-xs">
                                {{ mb_strtoupper(mb_substr($role->name, 0, 1)) }}
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <h3 class="text-xl font-black text-slate-900 truncate">{{ $role->name }}</h3>
                                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $role->active ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $role->active ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                                        {{ $role->active ? 'ACTIVO' : 'INACTIVO' }}
                                    </span>
                                    <span class="rounded-full bg-slate-100 border border-slate-200 px-2 py-0.5 text-[10px] font-black uppercase text-slate-500">
                                        {{ $role->is_system ? 'ROL BASE' : 'PERSONALIZADO' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">{{ $role->description ?: 'Sin descripción detallada.' }}</p>
                                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-[11px] font-bold text-slate-400 uppercase tracking-wide">
                                    <span class="flex items-center gap-1">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                        {{ $role->users_count }} {{ $role->users_count === 1 ? 'Usuario' : 'Usuarios' }}
                                    </span>
                                    <span class="flex items-center gap-1">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                                        {{ $role->permissions->count() }} de {{ $permissionTotal }} Permisos
                                    </span>
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[9px] text-slate-500 font-mono">{{ $role->slug }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <form method="post" action="{{ route('master.roles.toggle', $role) }}" data-confirm="{{ $role->active ? '¿Desactivar este rol y cerrar las sesiones de sus usuarios?' : '¿Activar nuevamente este rol?' }}">
                                @csrf @method('PATCH')
                                <button class="rounded-xl border px-4 py-2 text-xs font-bold transition shadow-xs {{ $role->active ? 'border-amber-200 text-amber-700 bg-white hover:bg-amber-50' : 'border-emerald-200 text-emerald-700 bg-white hover:bg-emerald-50' }}">
                                    {{ $role->active ? 'Desactivar Rol' : 'Activar Rol' }}
                                </button>
                            </form>

                            @if (! $role->is_system)
                                <form method="post" action="{{ route('master.roles.destroy', $role) }}" data-confirm="¿Eliminar definitivamente el rol {{ $role->name }}? Esta acción no se puede deshacer.">
                                    @csrf @method('DELETE')
                                    <button
                                        class="rounded-xl border border-red-200 bg-white px-4 py-2 text-xs font-bold text-red-600 transition shadow-xs hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50"
                                        @disabled($role->users_count > 0)
                                        title="{{ $role->users_count > 0 ? 'Reasigne sus usuarios antes de eliminarlo' : 'Eliminar rol' }}"
                                    >Eliminar</button>
                                </form>
                            @endif
                        </div>
                    </header>

                    <div class="p-6 bg-slate-50/50">
                        <form method="post" action="{{ route('master.roles.update', $role) }}">
                            @csrf @method('PUT')
                            
                            <div class="grid gap-5 md:grid-cols-[1fr_2fr_auto] md:items-end">
                                <label class="block">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Nombre de Rol</span>
                                    <input name="name" value="{{ $role->name }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs font-semibold text-slate-900">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Descripción Operativa</span>
                                    <input name="description" value="{{ $role->description }}" placeholder="Explique las responsabilidades del rol" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs font-semibold text-slate-900">
                                </label>
                                <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-blue-600">
                                    Actualizar Rol
                                </button>
                            </div>

                            <details class="group mt-6 rounded-2xl border border-slate-200 bg-white shadow-xs">
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 p-4 hover:bg-slate-50 transition">
                                    <span class="flex items-center gap-2">
                                        <span class="grid h-6 w-6 place-items-center rounded bg-blue-50 text-blue-600 text-xs font-black transition group-open:rotate-90">›</span>
                                        <span class="text-sm font-black text-slate-800">Modificar Permisos del Rol</span>
                                    </span>
                                    <span class="rounded-full bg-blue-100 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-blue-700">
                                        {{ $role->permissions->count() }} Permisos Asignados
                                    </span>
                                </summary>
                                <div class="border-t border-slate-100 bg-slate-50/50 p-5">
                                    <div class="mb-5 flex justify-end gap-2">
                                        <button type="button" data-permission-select-all="role-{{ $role->id }}-permissions" class="rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-xs font-bold text-blue-700 shadow-xs hover:bg-blue-50 transition">Seleccionar todos</button>
                                        <button type="button" data-permission-clear="role-{{ $role->id }}-permissions" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-600 shadow-xs hover:bg-slate-50 transition">Limpiar</button>
                                    </div>
                                    @include('master.roles.permissions', ['scope' => 'role-'.$role->id.'-permissions', 'selectedIds' => $role->permissions->pluck('id')])
                                </div>
                            </details>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
@endsection
