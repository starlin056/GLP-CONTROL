<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Orden {{ $order->uuid }} · GLP Control</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-100 via-blue-50 to-emerald-50 text-slate-900 antialiased">
    @php
        $status = [
            'pending_payment' => ['Pendiente de pago', 'bg-amber-100 text-amber-800'],
            'pending_review' => ['Comprobante en revisión', 'bg-blue-100 text-blue-800'],
            'payment_rejected' => ['Requiere corrección', 'bg-red-100 text-red-800'],
            'paid' => ['Pago confirmado', 'bg-emerald-100 text-emerald-800'],
            'activated' => ['Licencia activada', 'bg-emerald-100 text-emerald-800'],
        ][$order->status] ?? [ucfirst(str_replace('_', ' ', $order->status)), 'bg-slate-100 text-slate-700'];
        $pendingTransfer = $order->payments->flatMap(fn ($payment) => $payment->bankTransfer ? [$payment->bankTransfer] : [])->where('status', 'pending')->last();
        $rejectedTransfer = $order->payments->flatMap(fn ($payment) => $payment->bankTransfer ? [$payment->bankTransfer] : [])->where('status', 'rejected')->last();
    @endphp
    <header class="border-b border-white/10 bg-slate-950 text-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-5 py-4">
            <a href="{{ route('home') }}" class="text-xl font-black">GLP <span class="text-emerald-400">CONTROL</span></a>
            <a href="{{ route('login') }}" class="rounded-xl bg-white px-4 py-2.5 text-sm font-black text-slate-950">Iniciar sesión</a>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-5 py-10 lg:py-16">
        @if (session('status'))<div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-bold text-red-800">{{ $errors->first() }}</div>@endif

        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl">
            <div class="flex flex-col justify-between gap-4 border-b border-slate-200 bg-slate-50 p-6 sm:flex-row sm:items-center">
                <div><p class="text-xs font-black uppercase tracking-widest text-blue-600">Seguimiento de orden</p><h1 class="mt-1 break-all text-xl font-black">{{ $order->uuid }}</h1></div>
                <span class="w-fit rounded-full px-3 py-1.5 text-xs font-black {{ $status[1] }}">{{ $status[0] }}</span>
            </div>
            <div class="grid gap-6 p-6 sm:grid-cols-3">
                <div><p class="text-xs font-bold uppercase text-slate-400">Plan</p><p class="mt-1 font-black">{{ $order->plan_snapshot['name'] }}</p></div>
                <div><p class="text-xs font-bold uppercase text-slate-400">Empresa</p><p class="mt-1 font-black">{{ $order->company_trade_name ?: $order->company_legal_name }}</p></div>
                <div><p class="text-xs font-bold uppercase text-slate-400">Total</p><p class="mt-1 font-black">RD$ {{ number_format((float) $order->total, 2) }}</p></div>
            </div>
        </section>

        @if ($order->status === 'expired')
            <section class="mt-7 rounded-3xl border border-amber-200 bg-amber-50 p-8 text-center">
                <p class="text-xs font-black uppercase tracking-widest text-amber-700">Orden vencida</p>
                <h2 class="mt-2 text-3xl font-black">Debe generar una orden nueva</h2>
                <p class="mx-auto mt-3 max-w-xl text-sm leading-6 text-amber-900">La orden venció sin un comprobante pendiente. No realice una transferencia con esta referencia.</p>
                <a href="{{ route('home') }}#planes" class="mt-6 inline-block rounded-xl bg-amber-700 px-6 py-3 font-black text-white">Seleccionar un plan</a>
            </section>
        @elseif ($order->status === 'activated')
            <section class="mt-7 rounded-3xl border border-emerald-200 bg-emerald-50 p-8 text-center">
                <p class="text-xs font-black uppercase tracking-widest text-emerald-700">Proceso completado</p>
                <h2 class="mt-2 text-3xl font-black">Su licencia está activa</h2>
                <p class="mx-auto mt-3 max-w-xl text-sm leading-6 text-emerald-900">El administrador puede entrar al sistema. Si recibió un correo de establecimiento de contraseña, utilice ese enlace antes de iniciar sesión.</p>
                <a href="{{ route('login') }}" class="mt-6 inline-block rounded-xl bg-emerald-700 px-6 py-3 font-black text-white">Entrar a GLP Control</a>
            </section>
        @elseif ($order->payment_method === 'bank_transfer')
            <div class="mt-7 grid gap-7 lg:grid-cols-2">
                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-xs font-black uppercase tracking-widest text-blue-600">Datos para transferir</p>
                    @if ($bankConfigured)
                        <dl class="mt-5 space-y-4 text-sm">
                            <div><dt class="text-slate-400">Banco</dt><dd class="font-black">{{ $bank['bank_name'] }}</dd></div>
                            <div><dt class="text-slate-400">Titular</dt><dd class="font-black">{{ $bank['account_holder'] }}</dd></div>
                            <div><dt class="text-slate-400">Tipo y cuenta</dt><dd class="font-black">{{ $bank['account_type'] }} · {{ $bank['account_number'] }}</dd></div>
                            @if ($bank['identity'])<div><dt class="text-slate-400">RNC / identificación</dt><dd class="font-black">{{ $bank['identity'] }}</dd></div>@endif
                            <div><dt class="text-slate-400">Monto exacto</dt><dd class="text-xl font-black text-blue-700">RD$ {{ number_format((float) $order->total, 2) }}</dd></div>
                        </dl>
                        @if ($bank['instructions'])<p class="mt-5 rounded-xl bg-blue-50 p-4 text-xs leading-5 text-blue-900">{{ $bank['instructions'] }}</p>@endif
                    @else
                        <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-900">
                            Los datos bancarios todavía no están publicados. Conserve esta orden y solicítelos por el canal comercial.
                        </div>
                        <a href="https://wa.me/18299437780" target="_blank" rel="noopener noreferrer" class="mt-5 inline-block rounded-xl bg-emerald-600 px-5 py-3 text-sm font-black text-white">Solicitar datos por WhatsApp</a>
                    @endif
                </section>

                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-xs font-black uppercase tracking-widest text-blue-600">Comprobante</p>
                    @if ($pendingTransfer)
                        <h2 class="mt-2 text-2xl font-black">Estamos verificando su transferencia</h2>
                        <p class="mt-3 text-sm leading-6 text-slate-500">Referencia {{ $pendingTransfer->reference }} por RD$ {{ number_format((float) $pendingTransfer->amount, 2) }}.</p>
                    @else
                        @if ($rejectedTransfer)
                            <div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><b>Observación:</b> {{ $rejectedTransfer->review_notes }}</div>
                        @endif
                        <h2 class="mt-2 text-2xl font-black">{{ $rejectedTransfer ? 'Enviar comprobante corregido' : 'Registrar transferencia' }}</h2>
                        <form method="post" enctype="multipart/form-data" action="{{ route('checkout.transfer.store', ['checkoutOrder' => $order, 'token' => $order->public_token]) }}" class="mt-5 space-y-4">
                            @csrf
                            <input type="hidden" name="token" value="{{ $order->public_token }}">
                            <label>Banco desde donde transfirió<input name="bank_name" value="{{ old('bank_name') }}" required></label>
                            <label>Nombre del titular<input name="account_holder" value="{{ old('account_holder') }}" required></label>
                            <label>Número de referencia<input name="reference" value="{{ old('reference') }}" required></label>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label>Fecha y hora<input type="datetime-local" name="transferred_at" value="{{ old('transferred_at', now()->format('Y-m-d\TH:i')) }}" required></label>
                                <label>Monto transferido<input type="number" name="amount" min="0.01" step="0.01" value="{{ old('amount', $order->total) }}" required></label>
                            </div>
                            <label>
                                Comprobante {{ $receiptPdfEnabled ? 'PDF, JPG o PNG' : 'JPG o PNG' }}
                                <input type="file" name="receipt" accept="{{ $receiptPdfEnabled ? '.pdf,.jpg,.jpeg,.png' : '.jpg,.jpeg,.png' }}" required>
                            </label>
                            @unless ($receiptPdfEnabled)
                                <p class="rounded-xl bg-amber-50 p-3 text-xs leading-5 text-amber-900">Por seguridad, este hosting acepta el comprobante como captura JPG o PNG. Los PDF requieren un servicio antivirus conectado.</p>
                            @endunless
                            <button class="w-full rounded-xl bg-blue-600 px-5 py-3 font-black text-white">Enviar a revisión</button>
                        </form>
                    @endif
                </section>
            </div>
        @endif
    </main>
</body>
</html>
