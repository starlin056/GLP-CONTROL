@extends('layouts.master')
@section('title', 'Licencia activada · Master')
@section('heading', 'Activación completada')
@section('content')
<section class="mx-auto max-w-3xl rounded-3xl border border-emerald-200 bg-white p-8 shadow-sm">
    <p class="text-xs font-black uppercase tracking-widest text-emerald-700">Pago confirmado</p>
    <h2 class="mt-2 text-3xl font-black">{{ $order->company->trade_name ?: $order->company->legal_name }}</h2>
    <p class="mt-2 text-slate-500">La licencia {{ $order->plan_snapshot['name'] }} fue activada y vinculada a la orden.</p>
    <div class="mt-6 rounded-2xl bg-slate-50 p-5">
        <p class="font-black">{{ $user->name }}</p>
        <p class="text-sm text-slate-500">{{ $user->email }}</p>
    </div>
    @if ($temporary_password && ! $mailSent)
        <div class="mt-5 rounded-2xl bg-slate-950 p-6 text-white">
            <p class="text-xs font-bold uppercase text-slate-400">Contraseña temporal — se muestra una sola vez</p>
            <code class="mt-3 block break-all text-2xl font-black text-emerald-300">{{ $temporary_password }}</code>
            <p class="mt-3 text-xs text-slate-400">El usuario deberá cambiarla al iniciar sesión. El correo automático está desactivado hasta configurar un proveedor transaccional.</p>
        </div>
    @elseif ($mailSent)
        <div class="mt-5 rounded-xl bg-blue-50 p-4 text-sm font-bold text-blue-800">Se enviaron la confirmación y el enlace para establecer la contraseña.</div>
    @else
        <div class="mt-5 rounded-xl bg-amber-50 p-4 text-sm font-bold text-amber-900">La orden ya estaba activada; no se generó una contraseña nueva.</div>
    @endif
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ route('master.payments.show', $order) }}" class="rounded-xl bg-blue-600 px-5 py-3 font-black text-white">Ver orden</a>
        <a href="{{ route('master.payments.index') }}" class="rounded-xl border border-slate-300 px-5 py-3 font-black text-slate-600">Volver a pagos</a>
    </div>
</section>
@endsection
