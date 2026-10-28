<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pagar con PayPal · GLP Control</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <main class="mx-auto flex min-h-screen max-w-lg flex-col justify-center px-5 py-10">
        <div class="rounded-3xl border border-slate-200 bg-white p-8 shadow-xl">
            <p class="text-xs font-black uppercase tracking-widest text-blue-600">Pago seguro</p>
            <h1 class="mt-2 text-2xl font-black">Confirmar con PayPal</h1>
            <p class="mt-2 text-sm text-slate-600">{{ $order->company_legal_name }} · Plan {{ $order->plan?->name }}</p>
            <p class="mt-4 text-3xl font-black text-emerald-700">RD$ {{ number_format((float) $order->total, 2) }}</p>
            <div id="paypal-button-container" class="mt-6"></div>
            <p id="paypal-status" class="mt-4 text-xs text-slate-500"></p>
            <a href="{{ route('checkout.show', ['checkoutOrder' => $order, 'token' => request('token')]) }}" class="mt-6 inline-block text-sm font-bold text-blue-600 hover:underline">← Volver al estado de la orden</a>
        </div>
    </main>
    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            const config = {
                clientId: @json($clientId),
                createOrderUrl: @json($createOrderUrl),
                captureUrl: @json($captureUrl),
                token: @json(request('token')),
                csrf: @json(csrf_token()),
                sandbox: @json($sandbox),
            };
            const statusEl = document.getElementById('paypal-status');
            let checkoutOrderUuid = @json($order->uuid);

            const script = document.createElement('script');
            script.src = `https://www.${config.sandbox ? 'sandbox.' : ''}paypal.com/sdk/js?client-id=${encodeURIComponent(config.clientId)}&currency=DOP&intent=capture`;
            script.onload = () => {
                window.paypal.Buttons({
                    createOrder: async () => {
                        statusEl.textContent = 'Creando orden…';
                        const response = await fetch(config.createOrderUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({ token: config.token }),
                        });
                        const payload = await response.json();
                        if (!response.ok) throw new Error('No se pudo crear la orden.');
                        checkoutOrderUuid = payload.checkout_order_uuid;
                        statusEl.textContent = '';
                        return payload.paypal_order_id;
                    },
                    onApprove: async (data) => {
                        statusEl.textContent = 'Capturando pago…';
                        const response = await fetch(config.captureUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({ token: config.token, paypal_order_id: data.orderID }),
                        });
                        const payload = await response.json();
                        if (!response.ok) throw new Error('No se pudo confirmar el pago.');
                        statusEl.textContent = 'Pago confirmado. Redirigiendo…';
                        window.location.href = payload.redirect;
                    },
                    onError: () => { statusEl.textContent = 'Error de PayPal. Intente nuevamente.'; },
                }).render('#paypal-button-container');
            };
            document.head.appendChild(script);
        })();
    </script>
</body>
</html>
