@extends('layouts.master')

@section('title', 'Usuarios · Master')
@section('heading', 'Usuarios de empresas')

@section('content')
    <details class="mb-7 rounded-2xl border border-blue-200 bg-white shadow-sm">
        <summary class="cursor-pointer p-6 font-black text-blue-700">+ Crear usuario y asignar asiento</summary>
        <form method="post" action="{{ route('master.users.store') }}" class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-3">
            @csrf
            <label>Empresa
                <select name="company_id" required>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->trade_name ?: $company->legal_name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Estación
                <select name="station_id" required>
                    @foreach ($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->company->trade_name ?: $station->company->legal_name }} · {{ $station->name }}</option>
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
            <label>Nombre<input name="name" value="{{ old('name') }}" required></label>
            <label>Correo<input type="email" name="email" value="{{ old('email') }}" required></label>
            <div class="flex items-end"><button class="rounded-xl bg-blue-600 px-6 py-3 font-bold text-white">Crear usuario</button></div>
        </form>
    </details>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 p-6"><h2 class="font-black">Usuarios registrados</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Usuario</th>
                        <th class="px-5 py-3">Empresa</th>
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
                            <td class="px-5 py-4">{{ $user->company?->trade_name ?: $user->company?->legal_name }}</td>
                            <td class="px-5 py-4">{{ $user->station?->name }}</td>
                            <td class="px-5 py-4">{{ $user->role_label }}</td>
                            <td class="px-5 py-4">
                                {{ $user->active ? 'Activo' : 'Inactivo' }}
                                @if ($user->must_change_password)
                                    <br><span class="text-xs text-amber-600">Cambio pendiente</span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex flex-wrap gap-2">
                                    <details>
                                        <summary class="cursor-pointer rounded-lg border px-3 py-2 text-xs font-bold">Editar</summary>
                                        <form method="post" action="{{ route('master.users.update', $user) }}" class="mt-3 grid min-w-72 gap-3 rounded-xl border bg-slate-50 p-4">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="company_id" value="{{ $user->company_id }}">
                                            <label>Nombre<input name="name" value="{{ $user->name }}" required></label>
                                            <label>Correo<input type="email" name="email" value="{{ $user->email }}" required></label>
                                            <label>Estación
                                                <select name="station_id" required>
                                                    @foreach ($stations->where('company_id', $user->company_id) as $station)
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
                                    <form method="post" action="{{ route('master.users.toggle', $user) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="rounded-lg border px-3 py-2 text-xs font-bold">{{ $user->active ? 'Desactivar' : 'Activar' }}</button>
                                    </form>
                                    <form method="post" action="{{ route('master.users.reset-password', $user) }}">
                                        @csrf
                                        <button class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-bold text-blue-700">Nueva clave</button>
                                    </form>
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
