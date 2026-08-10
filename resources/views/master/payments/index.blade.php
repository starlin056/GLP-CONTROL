@extends('layouts.master')
@section('title', 'Pagos y órdenes · Master')
@section('heading', 'Pagos y órdenes')
@section('content')
<div class="mb-6 rounded-2xl border p-4 text-sm {{ $mailDiagnostics['ready'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-950' }}">
    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
        <p><b>Correo transaccional:</b> {{ $mailDiagnostics['message'] }}</p>
        <span class="shrink-0 rounded-full bg-white/70 px-3 py-1 text-xs font-black uppercase">{{ $mailDiagnostics['mailer'] }} · cola {{ $mailDiagnostics['queue'] }}</span>
    </div>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
    @foreach ([
        ['Pendientes de revisión', $stats['pending_review'], 'text-blue-700'],
        ['Licencias activadas', $stats['activated'], 'text-emerald-700'],
        ['Pagos rechazados', $stats['rejected'], 'text-red-700'],
        ['Incidencias', $stats['incidents'], 'text-amber-700'],
        ['Total confirmado', 'RD$ '.number_format((float) $stats['total_paid'], 2), 'text-slate-950'],
    ] as [$label, $value, $color])
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-400">{{ $label }}</p><p class="mt-2 text-2xl font-black {{ $color }}">{{ $value }}</p></article>
    @endforeach
</div>

<details class="mt-6 overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-sm" {{ $errors->any() ? 'open' : '' }}>
    <summary class="cursor-pointer p-5 font-black text-blue-700">Configuración de transferencia y estado CardNET</summary>
    <form method="post" action="{{ route('master.payments.settings.update') }}" class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-2 xl:grid-cols-3">
        @csrf @method('PUT')
        <label class="flex items-center gap-3 rounded-xl bg-blue-50 p-4 md:col-span-2 xl:col-span-3">
            <input type="checkbox" name="bank_transfer_enabled" value="1" @checked($settings?->bank_transfer_enabled ?? config('payments.bank_transfer.enabled'))>
            Publicar transferencia bancaria en el checkout
        </label>
        <label>Banco<input name="bank_name" value="{{ old('bank_name', $settings?->bank_name ?? config('payments.bank_transfer.bank_name')) }}"></label>
        <label>Titular de la cuenta<input name="account_holder" value="{{ old('account_holder', $settings?->account_holder ?? config('payments.bank_transfer.account_holder')) }}"></label>
        <label>Tipo de cuenta<input name="account_type" value="{{ old('account_type', $settings?->account_type ?? config('payments.bank_transfer.account_type')) }}" placeholder="Corriente o ahorros"></label>
        <label>Número de cuenta<input name="account_number" value="{{ old('account_number', $settings?->account_number ?? config('payments.bank_transfer.account_number')) }}"></label>
        <label>RNC / identificación<input name="identity" value="{{ old('identity', $settings?->identity ?? config('payments.bank_transfer.identity')) }}"></label>
        <label>Estado de afiliación CardNET
            <select name="cardnet_status" required>
                @foreach (['not_requested'=>'No solicitada','requested'=>'Solicitada','sandbox'=>'Credenciales sandbox','certification'=>'En certificación','approved'=>'Aprobada','rejected'=>'Rechazada','suspended'=>'Suspendida'] as $value=>$label)
                    <option value="{{ $value }}" @selected(old('cardnet_status', $settings?->cardnet_status ?? 'not_requested') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="md:col-span-2 xl:col-span-3">Instrucciones para el cliente<textarea name="instructions" rows="3">{{ old('instructions', $settings?->instructions ?? config('payments.bank_transfer.instructions')) }}</textarea></label>
        <label class="md:col-span-2 xl:col-span-3">Notas internas de CardNET<textarea name="cardnet_notes" rows="3">{{ old('cardnet_notes', $settings?->cardnet_notes) }}</textarea></label>
        <button class="rounded-xl bg-blue-600 px-5 py-3 font-black text-white">Guardar configuración</button>
    </form>
</details>

<form class="my-6 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row">
    <select name="status">
        <option value="">Todos los estados</option>
        @foreach (['pending_payment'=>'Pendiente de pago','pending_review'=>'En revisión','payment_rejected'=>'Rechazado','activated'=>'Activado','refunded'=>'Reembolsado','disputed'=>'En contracargo','reversed'=>'Reversado','expired'=>'Vencido'] as $value=>$label)
            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <select name="method">
        <option value="">Todos los métodos</option>
        <option value="bank_transfer" @selected(request('method') === 'bank_transfer')>Transferencia</option>
        <option value="cardnet" @selected(request('method') === 'cardnet')>CardNET</option>
    </select>
    <button class="rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-bold text-white">Filtrar</button>
    <a href="{{ route('master.payments.index') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-center text-sm font-bold text-slate-600">Limpiar</a>
</form>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Orden</th><th class="px-5 py-3">Cliente</th><th class="px-5 py-3">Plan</th><th class="px-5 py-3">Método</th><th class="px-5 py-3">Total</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3"></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($orders as $order)
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-4"><b>{{ Str::limit($order->uuid, 13) }}</b><br><span class="text-xs text-slate-400">{{ $order->created_at->format('d/m/Y H:i') }}</span></td>
                        <td class="px-5 py-4"><b>{{ $order->customer_name }}</b><br><span class="text-xs text-slate-500">{{ $order->customer_email }}</span></td>
                        <td class="px-5 py-4">{{ $order->plan_snapshot['name'] }}</td>
                        <td class="px-5 py-4">{{ $order->payment_method === 'bank_transfer' ? 'Transferencia' : 'CardNET' }}</td>
                        <td class="px-5 py-4 font-black">RD$ {{ number_format((float) $order->total, 2) }}</td>
                        <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $order->status === 'activated' ? 'bg-emerald-50 text-emerald-700' : ($order->status === 'pending_review' ? 'bg-blue-50 text-blue-700' : ($order->status === 'payment_rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700')) }}">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span></td>
                        <td class="px-5 py-4 text-right"><a class="font-bold text-blue-700" href="{{ route('master.payments.show', $order) }}">Revisar →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-12 text-center text-slate-500">No existen órdenes con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 p-5">{{ $orders->links() }}</div>
</section>
@endsection
