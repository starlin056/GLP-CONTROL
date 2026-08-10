@extends('layouts.master')
@section('title', 'Planes comerciales · Master')
@section('heading', 'Planes comerciales')
@section('content')
<div class="mb-7">
    <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Oferta pública</p>
    <h2 class="mt-1 text-3xl font-black">Planes, precios y límites</h2>
    <p class="mt-2 text-sm text-slate-500">Los cambios se reflejan en la página principal y en las nuevas órdenes. Las órdenes existentes conservan su precio original.</p>
</div>

<details class="mb-7 overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-sm">
    <summary class="cursor-pointer p-6 font-black text-blue-700">+ Crear plan comercial</summary>
    <form method="post" action="{{ route('master.plans.store') }}" class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-3">
        @csrf
        <label>Nombre<input name="name" required></label>
        <label>Código<input name="code" placeholder="Se genera desde el nombre"></label>
        <label>Precio mensual RD$<input type="number" name="price" min="0.01" step="0.01" required></label>
        <input type="hidden" name="currency" value="DOP">
        <label>Duración en días<input type="number" name="billing_period_days" value="30" min="1" required></label>
        <label>Usuarios máximos<input type="number" name="max_users" value="5" min="1" required></label>
        <label>Estaciones máximas<input type="number" name="max_stations" value="1" min="1" required></label>
        <label>Orden<input type="number" name="sort_order" value="40" min="0" required></label>
        <label class="flex items-center gap-2 pt-8"><input type="checkbox" name="featured" value="1"> Destacado</label>
        <label class="flex items-center gap-2 pt-8"><input type="checkbox" name="active" value="1" checked> Activo</label>
        <label class="md:col-span-3">Descripción<textarea name="description" rows="2"></textarea></label>
        <label class="md:col-span-3">Características, una por línea<textarea name="features_text" rows="5"></textarea></label>
        <button class="rounded-xl bg-blue-600 px-5 py-3 font-black text-white">Crear plan</button>
    </form>
</details>

<div class="grid gap-6 xl:grid-cols-2">
    @foreach ($plans as $plan)
        <article class="rounded-2xl border {{ $plan->active ? 'border-slate-200' : 'border-amber-200' }} bg-white p-6 shadow-sm">
            <div class="mb-5 flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest {{ $plan->active ? 'text-blue-600' : 'text-amber-700' }}">{{ $plan->active ? 'Publicado' : 'Desactivado' }}</p>
                    <h3 class="mt-1 text-2xl font-black">{{ $plan->name }}</h3>
                    <p class="text-sm text-slate-500">{{ $plan->code }}</p>
                </div>
                <form method="post" action="{{ route('master.plans.toggle', $plan) }}">@csrf @method('PATCH')<button class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold">{{ $plan->active ? 'Desactivar' : 'Activar' }}</button></form>
            </div>
            <form method="post" action="{{ route('master.plans.update', $plan) }}" class="grid gap-4 sm:grid-cols-2">
                @csrf @method('PUT')
                <label>Nombre<input name="name" value="{{ $plan->name }}" required></label>
                <label>Código<input name="code" value="{{ $plan->code }}" required></label>
                <label>Precio RD$<input type="number" name="price" value="{{ $plan->price }}" min="0.01" step="0.01" required></label>
                <input type="hidden" name="currency" value="DOP">
                <label>Duración<input type="number" name="billing_period_days" value="{{ $plan->billing_period_days }}" min="1" required></label>
                <label>Usuarios<input type="number" name="max_users" value="{{ $plan->max_users }}" min="1" required></label>
                <label>Estaciones<input type="number" name="max_stations" value="{{ $plan->max_stations }}" min="1" required></label>
                <label>Orden<input type="number" name="sort_order" value="{{ $plan->sort_order }}" min="0" required></label>
                <div class="flex items-center gap-5 pt-7">
                    <label class="flex items-center gap-2"><input type="checkbox" name="featured" value="1" @checked($plan->featured)> Destacado</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked($plan->active)> Activo</label>
                </div>
                <label class="sm:col-span-2">Descripción<textarea name="description" rows="2">{{ $plan->description }}</textarea></label>
                <label class="sm:col-span-2">Características<textarea name="features_text" rows="5">{{ implode("\n", $plan->features ?? []) }}</textarea></label>
                <button class="rounded-xl bg-slate-950 px-5 py-3 font-black text-white">Guardar cambios</button>
            </form>
        </article>
    @endforeach
</div>
@endsection
