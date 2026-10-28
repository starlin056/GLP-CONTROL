@extends('layouts.app')

@section('title', 'Usuarios · GLP Control')
@section('heading', 'Usuarios')

@section('content')
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Acceso de la empresa</p>
            <h1 class="text-3xl font-black">Usuarios</h1>
            <p class="mt-2 text-sm text-slate-500">Cree cuentas sin superar los asientos autorizados por la licencia.</p>
        </div>

        @if ($license)
            <div class="rounded-2xl border border-blue-200 bg-blue-50 px-5 py-3 text-sm text-blue-900">
                <b>{{ $occupied }} / {{ $license->max_users }}</b> asientos · vence {{ $license->ends_at->format('d/m/Y') }}
            </div>
        @else
            <div class="rounded-2xl border border-red-200 bg-red-50 px-5 py-3 text-sm font-bold text-red-800">Sin licencia activa</div>
        @endif
    </div>

    @if (session('status'))
        <div class="mb-5 rounded-xl bg-emerald-50 p-4 text-sm font-bold text-emerald-800">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-xl bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    @can('users.create')
        <details class="mb-7 rounded-2xl border border-blue-200 bg-white shadow-sm">
            <summary class="cursor-pointer p-6 font-black text-blue-700">+ Crear usuario</summary>
            <form method="post" action="{{ route('users.store') }}" class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-2 xl:grid-cols-4">
                @csrf
                <label>Nombre<input name="name" value="{{ old('name') }}" required></label>
                <label>Correo<input type="email" name="email" value="{{ old('email') }}" required></label>
                <label>Estación
                    <select name="station_id" required>
                        @foreach ($stations as $station)
                            <option value="{{ $station->id }}">{{ $station->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Rol
                    <select name="role_id" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">{{ $role->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="rounded-xl bg-blue-600 px-5 py-3 font-bold text-white">Crear y asignar licencia</button>
            </form>
        </details>
    @endcan

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Usuario</th>
                        <th class="px-5 py-3">Estación</th>
                        <th class="px-5 py-3">Rol</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($users as $user)
                        <tr>
                            <td class="px-5 py-4"><b>{{ $user->name }}</b><br><span class="text-xs text-slate-500">{{ $user->email }}</span></td>
                            <td class="px-5 py-4">{{ $user->station?->name }}</td>
                            <td class="px-5 py-4">{{ $user->role_label }}</td>
                            <td class="px-5 py-4">
                                <span class="font-bold {{ $user->active ? 'text-emerald-700' : 'text-red-700' }}">{{ $user->active ? 'Activo' : 'Inactivo' }}</span>
                                @if ($user->must_change_password)
                                    <br><span class="text-xs text-amber-600">Cambio de clave pendiente</span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex flex-wrap gap-2">
                                    @can('users.update')
                                        <details>
                                            <summary class="cursor-pointer rounded-lg border px-3 py-2 text-xs font-bold">Editar</summary>
                                            <form method="post" action="{{ route('users.update', $user) }}" class="mt-3 grid min-w-72 gap-3 rounded-xl border bg-slate-50 p-4">
                                                @csrf
                                                @method('PUT')
                                                <label>Nombre<input name="name" value="{{ $user->name }}" required></label>
                                                <label>Correo<input type="email" name="email" value="{{ $user->email }}" required></label>
                                                <label>Estación
                                                    <select name="station_id" required>
                                                        @foreach ($stations as $station)
                                                            <option value="{{ $station->id }}" @selected($station->id === $user->station_id)>{{ $station->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label>Rol
                                                    <select name="role_id" required>
                                                        @foreach ($roles as $role)
                                                            <option value="{{ $role->id }}" @selected($role->id === $user->role_id)>{{ $role->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <button class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white">Guardar cambios</button>
                                            </form>
                                        </details>
                                    @endcan
                                    @can('users.activate')
                                        <form method="post" action="{{ route('users.toggle', $user) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="rounded-lg border px-3 py-2 text-xs font-bold">{{ $user->active ? 'Desactivar' : 'Activar' }}</button>
                                        </form>
                                    @endcan
                                    @can('users.reset_password')
                                        <form method="post" action="{{ route('users.reset-password', $user) }}">
                                            @csrf
                                            <button class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-bold text-blue-700">Nueva clave</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-5">{{ $users->links() }}</div>
    </section>
@endsection
