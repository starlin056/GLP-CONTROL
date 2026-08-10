@extends('layouts.master')

@section('title', 'Roles y permisos · Master')
@section('heading', 'Roles y permisos')

@section('content')
    @php
        $activeRoles = $roles->where('active', true)->count();
        $inactiveRoles = $roles->count() - $activeRoles;
        $permissionTotal = $modules->sum(fn ($module) => $module->permissions->count());
    @endphp

    <div class="mb-7 flex flex-col justify-between gap-5 xl:flex-row xl:items-end">
        <div class="max-w-3xl">
            <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">Seguridad y acceso</p>
            <h2 class="mt-2 text-3xl font-black tracking-tight text-slate-950">Permisos organizados por responsabilidad</h2>
            <p class="mt-2 text-sm leading-6 text-slate-500">Controle qué módulos y acciones puede utilizar cada rol. Los cambios se aplican a todas las empresas y el usuario Master conserva siempre el acceso total.</p>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div class="rounded-2xl border border-slate-200 bg-white px-5 py-4 text-center shadow-sm"><b class="block text-2xl text-slate-950">{{ $roles->count() }}</b><span class="text-xs font-bold uppercase text-slate-400">Roles</span></div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-center"><b class="block text-2xl text-emerald-700">{{ $activeRoles }}</b><span class="text-xs font-bold uppercase text-emerald-600">Activos</span></div>
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-center"><b class="block text-2xl text-amber-700">{{ $inactiveRoles }}</b><span class="text-xs font-bold uppercase text-amber-600">Inactivos</span></div>
        </div>
    </div>

    <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950">
        <b>Importante:</b> al desactivar un rol, sus usuarios pierden inmediatamente el acceso y sus sesiones se cierran. Los roles base pueden desactivarse, pero no eliminarse.
    </div>

    <details class="mb-8 overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 p-6 hover:bg-blue-50/60">
            <span>
                <span class="block text-lg font-black text-slate-950">Crear un rol personalizado</span>
                <span class="mt-1 block text-sm text-slate-500">Defina un nombre y seleccione únicamente los permisos necesarios.</span>
            </span>
            <span class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-black text-white">+ Nuevo rol</span>
        </summary>

        <form method="post" action="{{ route('master.roles.store') }}" class="border-t border-slate-100 p-6">
            @csrf
            <div class="grid gap-5 md:grid-cols-2">
                <label>Nombre del rol<input name="name" value="{{ old('name') }}" placeholder="Ej. Encargado de estación" required></label>
                <label>Descripción<input name="description" value="{{ old('description') }}" placeholder="Responsabilidades principales del rol"></label>
            </div>

            <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                <div><h3 class="font-black text-slate-900">Permisos iniciales</h3><p class="text-xs text-slate-500">{{ $permissionTotal }} permisos disponibles en {{ $modules->count() }} módulos.</p></div>
                <div class="flex gap-2">
                    <button type="button" data-permission-select-all="new-role-permissions" class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-bold text-blue-700">Seleccionar todos</button>
                    <button type="button" data-permission-clear="new-role-permissions" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600">Limpiar</button>
                </div>
            </div>

            <div id="new-role-permissions" class="mt-4 grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                @foreach ($modules as $module)
                    <fieldset class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                        <legend class="px-2 text-sm font-black text-slate-800">{{ $module->name }}</legend>
                        <div class="mt-2 space-y-2">
                            @foreach ($module->permissions as $permission)
                                <label class="flex cursor-pointer items-start gap-3 rounded-lg p-2 text-sm font-medium hover:bg-white">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(in_array($permission->id, old('permissions', [])))>
                                    <span>{{ $permission->name }}<small class="mt-0.5 block font-mono text-[10px] font-normal text-slate-400">{{ $permission->key }}</small></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>

            <div class="mt-6 flex justify-end"><button class="rounded-xl bg-blue-600 px-6 py-3 font-black text-white shadow-lg shadow-blue-200">Crear rol personalizado</button></div>
        </form>
    </details>

    <div class="space-y-6">
        @foreach ($roles as $role)
            <article class="overflow-hidden rounded-2xl border {{ $role->active ? 'border-slate-200' : 'border-amber-200' }} bg-white shadow-sm">
                <header class="flex flex-col justify-between gap-5 border-b border-slate-100 p-6 lg:flex-row lg:items-center">
                    <div class="flex min-w-0 items-start gap-4">
                        <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl {{ $role->active ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-400' }} text-lg font-black">{{ mb_strtoupper(mb_substr($role->name, 0, 1)) }}</div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-xl font-black text-slate-950">{{ $role->name }}</h3>
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-black uppercase {{ $role->active ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $role->active ? 'Activo' : 'Inactivo' }}</span>
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-black uppercase text-slate-500">{{ $role->is_system ? 'Rol base' : 'Personalizado' }}</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">{{ $role->description ?: 'Sin descripción.' }}</p>
                            <div class="mt-2 flex flex-wrap gap-4 text-xs font-semibold text-slate-400">
                                <span>{{ $role->users_count }} {{ $role->users_count === 1 ? 'usuario asignado' : 'usuarios asignados' }}</span>
                                <span>{{ $role->permissions->count() }} de {{ $permissionTotal }} permisos</span>
                                <span class="font-mono">{{ $role->slug }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <form method="post" action="{{ route('master.roles.toggle', $role) }}" data-confirm="{{ $role->active ? '¿Desactivar este rol y cerrar las sesiones de sus usuarios?' : '¿Activar nuevamente este rol?' }}">
                            @csrf
                            @method('PATCH')
                            <button class="rounded-xl border px-4 py-2.5 text-sm font-black {{ $role->active ? 'border-amber-200 text-amber-700 hover:bg-amber-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">{{ $role->active ? 'Desactivar' : 'Reactivar' }}</button>
                        </form>

                        @if (! $role->is_system)
                            <form method="post" action="{{ route('master.roles.destroy', $role) }}" data-confirm="¿Eliminar definitivamente el rol {{ $role->name }}? Esta acción no se puede deshacer.">
                                @csrf
                                @method('DELETE')
                                <button
                                    class="rounded-xl border border-red-200 px-4 py-2.5 text-sm font-black text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-40"
                                    @disabled($role->users_count > 0)
                                    title="{{ $role->users_count > 0 ? 'Reasigne sus usuarios antes de eliminarlo' : 'Eliminar rol' }}"
                                >Eliminar</button>
                            </form>
                        @endif
                    </div>
                </header>

                <form method="post" action="{{ route('master.roles.update', $role) }}" class="p-6">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] md:items-end">
                        <label>Nombre<input name="name" value="{{ $role->name }}" required></label>
                        <label>Descripción<input name="description" value="{{ $role->description }}" placeholder="Explique las responsabilidades del rol"></label>
                        <button class="rounded-xl bg-slate-950 px-5 py-3 font-black text-white hover:bg-blue-700">Guardar cambios</button>
                    </div>

                    <details class="mt-6 rounded-2xl border border-slate-200 bg-slate-50/60">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 font-black text-slate-800">
                            <span>Configurar permisos por módulo</span>
                            <span class="rounded-full bg-blue-100 px-3 py-1 text-xs text-blue-700">{{ $role->permissions->count() }} seleccionados</span>
                        </summary>
                        <div class="border-t border-slate-200 p-4">
                            <div class="mb-4 flex justify-end gap-2">
                                <button type="button" data-permission-select-all="role-{{ $role->id }}-permissions" class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-bold text-blue-700">Seleccionar todos</button>
                                <button type="button" data-permission-clear="role-{{ $role->id }}-permissions" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600">Limpiar</button>
                            </div>
                            <div id="role-{{ $role->id }}-permissions" class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                                @foreach ($modules as $module)
                                    <fieldset class="rounded-2xl border border-slate-200 bg-white p-4">
                                        <legend class="px-2 text-sm font-black text-slate-800">{{ $module->name }}</legend>
                                        <div class="mt-2 space-y-2">
                                            @foreach ($module->permissions as $permission)
                                                <label class="flex cursor-pointer items-start gap-3 rounded-lg p-2 text-sm font-medium hover:bg-slate-50">
                                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->permissions->contains($permission))>
                                                    <span>{{ $permission->name }}<small class="mt-0.5 block font-mono text-[10px] font-normal text-slate-400">{{ $permission->key }}</small></span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endforeach
                            </div>
                        </div>
                    </details>
                </form>
            </article>
        @endforeach
    </div>
@endsection
