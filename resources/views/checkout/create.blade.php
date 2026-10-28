<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Contrate GLP Control mediante transferencia bancaria o pago electrónico certificado.">
    <title>Contratar {{ $plan->name }} · GLP Control</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-100 via-blue-50 to-emerald-50 text-slate-900 antialiased">
    <header class="border-b border-white/10 bg-slate-950 text-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-5 py-4">
            <a href="{{ route('home') }}" class="text-xl font-black">GLP <span class="text-emerald-400">CONTROL</span></a>
            <a href="{{ route('login') }}" class="rounded-xl bg-white px-4 py-2.5 text-sm font-black text-slate-950">Iniciar sesión</a>
        </div>
    </header>

    <main class="mx-auto grid max-w-6xl gap-7 px-5 py-10 lg:grid-cols-[.75fr_1.25fr] lg:py-16">
        <aside class="h-fit rounded-3xl bg-slate-950 p-7 text-white shadow-2xl">
            <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-300">Plan seleccionado</p>
            <h1 class="mt-3 text-3xl font-black">{{ $plan->name }}</h1>
            <p class="mt-3 text-sm leading-6 text-slate-300">{{ $plan->description }}</p>
            <p class="mt-7 text-4xl font-black">RD$ {{ number_format((float) $plan->price, 2) }}</p>
            <p class="text-sm text-slate-400">por {{ $plan->monthlyDays() }} días</p>
            <div class="mt-6 grid grid-cols-2 gap-3 text-center text-xs font-bold">
                <span class="rounded-xl bg-white/10 px-3 py-3">{{ $plan->max_users }} usuarios</span>
                <span class="rounded-xl bg-white/10 px-3 py-3">{{ $plan->max_stations }} estaciones</span>
            </div>
            <ul class="mt-7 space-y-3 text-sm text-slate-200">
                @foreach ($plan->features ?? [] as $feature)
                    <li class="flex gap-2"><span class="font-black text-emerald-400">✓</span>{{ $feature }}</li>
                @endforeach
            </ul>
            <a href="{{ route('home') }}#planes" class="mt-8 inline-block text-sm font-bold text-blue-300">← Comparar otros planes</a>
        </aside>

        <section class="rounded-3xl border border-slate-200/80 bg-white/85 p-6 shadow-xl backdrop-blur sm:p-9">
            <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">Solicitud segura</p>
            <h2 class="mt-2 text-3xl font-black">Datos para crear su empresa</h2>
            <p class="mt-3 text-sm leading-6 text-slate-500">El RNC o la cédula se consultan en la DGII. La razón social tiene que coincidir con el registro oficial y la licencia solo se activa después de confirmar el pago.</p>

            @if ($errors->any())
                <div class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-bold text-red-800">{{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('checkout.store', $plan) }}" data-rnc-lookup data-rnc-url="{{ route('checkout.rnc-lookup') }}" class="mt-8 space-y-7">
                @csrf
                <fieldset>
                    <legend class="text-sm font-black text-slate-950">Responsable y futuro administrador</legend>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <label>Nombre y apellido<input name="customer_name" value="{{ old('customer_name') }}" required autocomplete="name" placeholder="Ej. María Pérez"></label>
                        <label>Correo electrónico<input type="email" name="customer_email" value="{{ old('customer_email') }}" required autocomplete="email" placeholder="Ej. maria.perez@empresa.com"></label>
                        <label class="sm:col-span-2">Teléfono<input name="customer_phone" value="{{ old('customer_phone') }}" required autocomplete="tel" inputmode="tel" placeholder="8095550101"></label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="text-sm font-black text-slate-950">Información de la empresa</legend>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <label>RNC o cédula
                            <input name="company_tax_id" data-rnc-input value="{{ old('company_tax_id') }}" required inputmode="numeric" placeholder="9 u 11 dígitos">
                            <span data-rnc-status class="mt-1 block text-xs font-semibold text-slate-500">Al completar el número se consulta la DGII. Solo se acepta un contribuyente activo.</span>
                        </label>
                        <label>Razón social<input name="company_legal_name" data-rnc-legal value="{{ old('company_legal_name') }}" required placeholder="Se completa con el registro oficial"></label>
                        <label>Nombre comercial<input name="company_trade_name" data-rnc-trade value="{{ old('company_trade_name') }}"></label>
                        <label>Nombre de la estación<input name="station_name" value="{{ old('station_name', 'Estación principal') }}" required></label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="text-sm font-black text-slate-950">Método de pago</legend>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @if ($paymentMethods['bank_transfer'] ?? false)
                            <label class="cursor-pointer rounded-2xl border border-slate-200 bg-slate-50 p-5 transition has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                                <span class="flex items-start gap-3">
                                    <input class="mt-1" type="radio" name="payment_method" value="bank_transfer" @checked(old('payment_method', 'bank_transfer') === 'bank_transfer')>
                                    <span><b class="block text-slate-950">Transferencia bancaria</b><small class="mt-1 block leading-5 text-slate-500">Suba el comprobante y espere la validación Master.</small></span>
                                </span>
                            </label>
                        @endif
                        @if ($paymentMethods['paypal'] ?? false)
                            <label class="cursor-pointer rounded-2xl border border-slate-200 bg-slate-50 p-5 transition has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                                <span class="flex items-start gap-3">
                                    <input class="mt-1" type="radio" name="payment_method" value="paypal" @checked(old('payment_method') === 'paypal')>
                                    <span><b class="block text-slate-950">PayPal</b><small class="mt-1 block leading-5 text-slate-500">Pague en línea y active su licencia al instante.</small></span>
                                </span>
                            </label>
                        @else
                            <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 opacity-75">
                                <b class="block text-slate-700">PayPal</b>
                                <small class="mt-1 block leading-5 text-slate-500">Se habilitará al configurar las credenciales de comercio en el servidor.</small>
                            </div>
                        @endif
                        @if ($paymentMethods['cardnet'] ?? false)
                            <label class="cursor-pointer rounded-2xl border border-slate-200 bg-slate-50 p-5 transition has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50">
                                <span class="flex items-start gap-3">
                                    <input class="mt-1" type="radio" name="payment_method" value="cardnet" @checked(old('payment_method') === 'cardnet')>
                                    <span><b class="block text-slate-950">Tarjeta con CardNET</b><small class="mt-1 block leading-5 text-slate-500">Procesamiento certificado con 3D Secure.</small></span>
                                </span>
                            </label>
                        @else
                            <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 opacity-75">
                                <b class="block text-slate-700">CardNET</b>
                                <small class="mt-1 block leading-5 text-slate-500">Se habilitará después de completar la afiliación y certificación comercial.</small>
                            </div>
                        @endif
                    </div>
                </fieldset>

                <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-4">
                    <input class="mt-1" type="checkbox" name="terms" value="1" @checked(old('terms')) required>
                    <span class="text-xs font-medium leading-5 text-slate-600">Confirmo que los datos son correctos, acepto los <a class="font-black text-blue-700 underline" href="{{ route('legal.terms') }}" target="_blank" rel="noopener noreferrer">Términos, Condiciones y Descargos</a>, y declaro haber leído la <a class="font-black text-blue-700 underline" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener noreferrer">Política de Privacidad</a> y la <a class="font-black text-blue-700 underline" href="{{ route('legal.security') }}" target="_blank" rel="noopener noreferrer">Política de Seguridad</a> (versión {{ config('legal.version') }}). Comprendo que la activación depende de la verificación definitiva del pago.</span>
                </label>

                <button class="w-full rounded-xl bg-blue-600 px-6 py-4 font-black text-white shadow-lg shadow-blue-200 transition hover:bg-blue-700">Crear orden por RD$ {{ number_format((float) $plan->price, 2) }}</button>
            </form>
        </section>
    </main>
</body>
</html>
