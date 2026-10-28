@extends('layouts.master')
@section('title', 'Pagos y órdenes · Master')
@section('heading', 'Control de Pagos y Órdenes SaaS')

@section('content')
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Cobros</p>
        <h2 class="mt-1 text-2xl font-black text-slate-900">Órdenes, transferencias y pasarela</h2>
        <p class="mt-1 text-xs text-slate-500">Revise pagos pendientes y mantenga los datos bancarios separados de las órdenes.</p>
    </div>
    <a href="{{ route('master.payments.create') }}" class="rounded-xl bg-blue-600 px-4 py-2.5 text-center text-sm font-bold text-white shadow-sm hover:bg-blue-700">+ Registrar pago manual</a>
</div>
<div class="space-y-6">
    {{-- Notificación de diagnóstico de correo --}}
    <div class="rounded-2xl border p-4 text-xs font-semibold {{ $mailDiagnostics['ready'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-950' }}">
        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
            <p><b>Correo transaccional:</b> {{ $mailDiagnostics['message'] }}</p>
            <span class="shrink-0 rounded-full bg-white/80 px-3 py-1 text-[11px] font-bold uppercase shadow-2xs">{{ $mailDiagnostics['mailer'] }} · cola {{ $mailDiagnostics['queue'] }}</span>
        </div>
    </div>

    {{-- Cuadrícula de KPIs de Pagos --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        @foreach ([
            ['Pendientes pago', $stats['pending_payment'] ?? 0, 'text-amber-700', 'bg-amber-50/50'],
            ['En revisión', $stats['pending_review'] ?? 0, 'text-blue-700', 'bg-blue-50/50'],
            ['Activadas', $stats['activated'] ?? 0, 'text-emerald-700', 'bg-emerald-50/50'],
            ['Canceladas', $stats['cancelled'] ?? 0, 'text-slate-700', 'bg-slate-50/50'],
            ['Rechazadas', $stats['rejected'] ?? 0, 'text-red-700', 'bg-red-50/50'],
            ['Total cobrado', 'RD$ '.number_format((float) ($stats['total_paid'] ?? 0), 2), 'text-slate-950', 'bg-slate-50/50'],
        ] as [$label, $value, $color, $bg])
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs transition hover:shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ $label }}</span>
                <p class="mt-1.5 text-xl font-black {{ $color }}">{{ $value }}</p>
            </article>
        @endforeach
    </div>

    {{-- Configuración de Pasarela y Cuentas Bancarias --}}
    <details class="rounded-3xl border border-blue-200 bg-white shadow-sm overflow-hidden" {{ $errors->any() ? 'open' : '' }}>
        <summary class="cursor-pointer p-5 font-black text-blue-700 hover:bg-blue-50/50 flex items-center justify-between transition">
            <span class="flex items-center gap-2">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700 text-sm font-black">⚙</span>
                <span>Configuración de Cuentas para Transferencia y CardNET</span>
            </span>
            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Ajustes de Cobro</span>
        </summary>
        <form method="post" action="{{ route('master.payments.settings.update') }}" class="grid gap-5 border-t border-slate-100 p-6 md:grid-cols-2 xl:grid-cols-3 bg-slate-50/30">
            @csrf @method('PUT')
            <label class="flex items-center gap-3 rounded-2xl bg-blue-50/80 border border-blue-200 p-4 md:col-span-2 xl:col-span-3 cursor-pointer">
                <input type="checkbox" name="bank_transfer_enabled" value="1" @checked($settings?->bank_transfer_enabled ?? config('payments.bank_transfer.enabled')) class="rounded border-slate-300 text-blue-600">
                <span class="text-sm font-bold text-blue-950">Publicar opción de transferencia bancaria en la pantalla de pago de clientes</span>
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Banco Receptor</span>
                <input name="bank_name" value="{{ old('bank_name', $settings?->bank_name ?? config('payments.bank_transfer.bank_name')) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Titular de la Cuenta</span>
                <input name="account_holder" value="{{ old('account_holder', $settings?->account_holder ?? config('payments.bank_transfer.account_holder')) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Tipo de Cuenta</span>
                <input name="account_type" value="{{ old('account_type', $settings?->account_type ?? config('payments.bank_transfer.account_type')) }}" placeholder="Corriente o Ahorros" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Número de Cuenta</span>
                <input name="account_number" value="{{ old('account_number', $settings?->account_number ?? config('payments.bank_transfer.account_number')) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">RNC o Identificación Fiscal</span>
                <input name="identity" value="{{ old('identity', $settings?->identity ?? config('payments.bank_transfer.identity')) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
            </label>
            <label class="block">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Estado de Afiliación CardNET</span>
                <select name="cardnet_status" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">
                    @foreach (['not_requested'=>'No solicitada','requested'=>'Solicitada','sandbox'=>'Credenciales sandbox','certification'=>'En certificación','approved'=>'Aprobada','rejected'=>'Rechazada','suspended'=>'Suspendida'] as $value=>$label)
                        <option value="{{ $value }}" @selected(old('cardnet_status', $settings?->cardnet_status ?? 'not_requested') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block md:col-span-2 xl:col-span-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Instrucciones de Pago para el Cliente</span>
                <textarea name="instructions" rows="2" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">{{ old('instructions', $settings?->instructions ?? config('payments.bank_transfer.instructions')) }}</textarea>
            </label>
            <label class="block md:col-span-2 xl:col-span-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Notas Internas de Integración CardNET</span>
                <textarea name="cardnet_notes" rows="2" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold text-slate-900">{{ old('cardnet_notes', $settings?->cardnet_notes) }}</textarea>
            </label>
            <div class="md:col-span-2 xl:col-span-3">
                <button class="rounded-xl bg-blue-600 px-6 py-3 font-bold text-white hover:bg-blue-700 transition shadow-xs">
                    Guardar Configuración de Cobro
                </button>
            </div>
        </form>
    </details>

    {{-- Filtro de Órdenes --}}
    <form class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs sm:flex-row sm:items-center">
        <select name="status" class="rounded-xl border border-slate-300 bg-slate-50/50 py-2.5 px-3 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none">
            <option value="">Todos los estados</option>
            @foreach (['pending_payment'=>'Pendiente de pago','pending_review'=>'En revisión','payment_rejected'=>'Rechazado','cancelled'=>'Cancelado','activated'=>'Activado','refunded'=>'Reembolsado','disputed'=>'En contracargo','reversed'=>'Reversado','expired'=>'Vencido'] as $value=>$label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="method" class="rounded-xl border border-slate-300 bg-slate-50/50 py-2.5 px-3 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none">
            <option value="">Todos los métodos</option>
            <option value="bank_transfer" @selected(request('method') === 'bank_transfer')>Transferencia bancaria</option>
            <option value="paypal" @selected(request('method') === 'paypal')>PayPal</option>
            <option value="cardnet" @selected(request('method') === 'cardnet')>CardNET</option>
        </select>
        <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-xs font-bold text-white hover:bg-slate-800 transition">
            Filtrar Órdenes
        </button>
        @if(request('status') || request('method'))
            <a href="{{ route('master.payments.index') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-center text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                Limpiar
            </a>
        @endif
    </form>

    {{-- Tabla de Órdenes --}}
    <section class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="overflow-x-auto scrollbar-thin">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50/80 text-left text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-4 font-bold min-w-[160px]">Orden</th>
                        <th class="px-6 py-4 font-bold min-w-[200px]">Cliente</th>
                        <th class="px-6 py-4 font-bold min-w-[140px]">Plan</th>
                        <th class="px-6 py-4 font-bold min-w-[130px]">Método</th>
                        <th class="px-6 py-4 font-bold min-w-[130px]">Total</th>
                        <th class="px-6 py-4 font-bold min-w-[130px]">Estado</th>
                        <th class="px-6 py-4 font-bold text-right min-w-[110px]">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($orders as $order)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-6 py-4">
                                <b class="font-mono text-slate-900">{{ Str::limit($order->uuid, 13) }}</b>
                                <span class="block text-xs text-slate-400 font-medium">{{ $order->created_at->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <b class="text-slate-900">{{ $order->customer_name }}</b>
                                <span class="block text-xs text-slate-500">{{ $order->customer_email }}</span>
                            </td>
                            <td class="px-6 py-4 font-bold text-slate-800">{{ $order->plan_snapshot['name'] }}</td>
                            <td class="px-6 py-4 text-xs font-semibold text-slate-600">
                                {{ match($order->payment_method) { 'paypal' => 'PayPal', 'cardnet' => 'CardNET', default => 'Transferencia' } }}
                            </td>
                            <td class="px-6 py-4 font-black text-slate-950 whitespace-nowrap">
                                RD$ {{ number_format((float) $order->total, 2) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @php
                                    $statusClass = match ($order->status) {
                                        'activated' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                                        'pending_review' => 'bg-blue-50 text-blue-700 border border-blue-200',
                                        'pending_payment' => 'bg-amber-50 text-amber-700 border border-amber-200',
                                        'payment_rejected' => 'bg-red-50 text-red-700 border border-red-200',
                                        'cancelled' => 'bg-slate-100 text-slate-700 border border-slate-300',
                                        default => 'bg-slate-50 text-slate-700 border border-slate-200',
                                    };
                                    $statusLabel = match ($order->status) {
                                        'pending_payment' => 'Pendiente pago',
                                        'pending_review' => 'En revisión',
                                        'activated' => 'Activado',
                                        'payment_rejected' => 'Rechazado',
                                        'cancelled' => 'Cancelado',
                                        'refunded' => 'Reembolsado',
                                        'disputed' => 'En disputa',
                                        'reversed' => 'Reversado',
                                        'expired' => 'Vencido',
                                        default => ucfirst(str_replace('_', ' ', $order->status)),
                                    };
                                @endphp
                                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold {{ $statusClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-50 hover:border-blue-300 transition shadow-2xs" href="{{ route('master.payments.show', $order) }}">
                                        Revisar →
                                    </a>
                                    @if (in_array($order->status, ['pending_payment', 'pending_review', 'payment_rejected'], true))
                                        <button type="button" class="open-cancel-order-modal rounded-xl border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs font-bold text-red-700 hover:bg-red-100 transition shadow-2xs cursor-pointer"
                                            data-order-uuid="{{ $order->uuid }}"
                                            data-order-customer="{{ $order->customer_name }}"
                                            data-order-plan="{{ $order->plan_snapshot['name'] }}"
                                            data-order-total="RD$ {{ number_format((float) $order->total, 2) }}"
                                            data-action-url="{{ route('master.payments.cancel', $order) }}">
                                            Cancelar
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                No existen órdenes registradas con estos filtros.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 p-4">{{ $orders->links() }}</div>
    </section>
</div>

{{-- Modal para cancelar solicitud pendiente --}}
<div id="cancel-order-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4" role="dialog" aria-modal="true" aria-labelledby="cancel-modal-title">
    <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl border border-slate-200 animate-in fade-in zoom-in-95 duration-150">
        <div class="flex items-start justify-between gap-4 mb-4">
            <div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-red-100 px-2.5 py-0.5 text-[11px] font-black uppercase tracking-wider text-red-800">
                    Cancelación de Orden
                </span>
                <h3 id="cancel-modal-title" class="mt-2 text-lg font-black text-slate-900">Cancelar Solicitud Pendiente</h3>
            </div>
            <button id="close-cancel-modal" type="button" class="grid h-8 w-8 place-items-center rounded-xl bg-slate-100 text-slate-500 hover:bg-slate-200 hover:text-slate-900 transition cursor-pointer" aria-label="Cerrar ventana">
                ✕
            </button>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600 space-y-1.5 mb-5">
            <div class="flex justify-between">
                <span class="text-slate-400 font-medium">Orden:</span>
                <b id="cancel-modal-order-uuid" class="font-mono text-slate-800"></b>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-400 font-medium">Cliente:</span>
                <b id="cancel-modal-customer" class="text-slate-900"></b>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-400 font-medium">Plan / Total:</span>
                <b id="cancel-modal-total" class="text-slate-900"></b>
            </div>
        </div>

        <p class="text-xs text-slate-600 mb-4 leading-relaxed">
            Esta acción anulará la solicitud comercial pendiente y liberará el límite de registros. No se generará factura ni licencia para el cliente.
        </p>

        <form id="cancel-order-form" method="POST" action="" class="space-y-4">
            @csrf
            <div>
                <label for="cancel-reason" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                    Motivo de la cancelación
                </label>
                <input id="cancel-reason" name="cancellation_reason" type="text" placeholder="Ej: Cliente desistió / Solicitud duplicada" maxlength="1000" class="w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs font-semibold text-slate-900 focus:border-red-500 focus:outline-none">
            </div>

            <div>
                <label for="cancel-admin-password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                    Contraseña Master <span class="text-red-500">*</span>
                </label>
                <input id="cancel-admin-password" name="admin_password" type="password" required autocomplete="current-password" placeholder="Contraseña de confirmación" class="w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs font-semibold text-slate-900 focus:border-red-500 focus:outline-none">
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button id="cancel-modal-dismiss" type="button" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                    Volver
                </button>
                <button type="submit" class="rounded-xl bg-red-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-red-700 transition cursor-pointer">
                    Confirmar Cancelación
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const modal = document.getElementById('cancel-order-modal');
    const form = document.getElementById('cancel-order-form');
    const orderUuidEl = document.getElementById('cancel-modal-order-uuid');
    const customerEl = document.getElementById('cancel-modal-customer');
    const totalEl = document.getElementById('cancel-modal-total');
    const passwordInput = document.getElementById('cancel-admin-password');
    const closeBtn = document.getElementById('close-cancel-modal');
    const dismissBtn = document.getElementById('cancel-modal-dismiss');

    if (!modal || !form) return;

    const openModal = (btn) => {
        const actionUrl = btn.dataset.actionUrl;
        const uuid = btn.dataset.orderUuid;
        const customer = btn.dataset.orderCustomer;
        const plan = btn.dataset.orderPlan;
        const total = btn.dataset.orderTotal;

        form.action = actionUrl;
        if (orderUuidEl) orderUuidEl.textContent = uuid;
        if (customerEl) customerEl.textContent = customer;
        if (totalEl) totalEl.textContent = `${plan} · ${total}`;
        if (passwordInput) passwordInput.value = '';

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => passwordInput?.focus(), 50);
    };

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    document.querySelectorAll('.open-cancel-order-modal').forEach((btn) => {
        btn.addEventListener('click', () => openModal(btn));
    });

    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (dismissBtn) dismissBtn.addEventListener('click', closeModal);

    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
})();
</script>
@endsection
