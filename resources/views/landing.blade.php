@php
    $manualUrl = 'https://glpcontrol.funtrekrd.com/MANUAL_USUARIO_GLP_CONTROL_PREMIUM.pdf';
    $canonical = url('/');
    $pageTitle = 'Software para estaciones de GLP en República Dominicana | GLP Control';
    $pageDescription = 'GLP Control administra ventas, inventario, dispensadores, caja, compras y facturación electrónica e-CF de su estación. Controle cada galón y contrate su licencia en línea.';
    $ogImage = url('/icons/icon-512.png');
    $whatsappText = 'Hola, estoy interesado en GLP Control para administrar mi estación de GLP. Me gustaría recibir asesoría comercial sobre los planes y agendar una demostración.';
    $whatsappUrl = 'https://wa.me/18299437780?text='.rawurlencode($whatsappText);
    $nav = [
        ['#problemas', 'Soluciones'],
        ['#funcionalidades', 'Módulos'],
        ['#facturacion-ecf', 'e-CF DGII'],
        ['#planes', 'Planes'],
        ['#preguntas', 'Preguntas'],
    ];
    $modules = ['Panel general', 'Punto de venta', 'Tanques y aforo', 'Dispensadores', 'Turnos y caja', 'Facturación e-CF', 'Reportes'];
@endphp
<!doctype html>
<html lang="es" class="lp scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:150">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_DO">
    <meta property="og:site_name" content="GLP Control">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:alt" content="Icono de GLP Control">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @include('components.pwa-head')
    @vite(['resources/css/app.css'])
    <script type="application/ld+json" nonce="{{ $cspNonce ?? '' }}">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                'name' => 'GLP Control',
                'url' => $canonical,
                'logo' => $ogImage,
                'description' => $pageDescription,
                'areaServed' => 'DO',
                'contactPoint' => [
                    '@type' => 'ContactPoint',
                    'telephone' => '+1-829-943-7780',
                    'email' => config('legal.contact_email'),
                    'contactType' => 'sales',
                    'areaServed' => 'DO',
                    'availableLanguage' => ['es'],
                ],
            ],
            [
                '@type' => 'WebSite',
                'name' => 'GLP Control',
                'url' => $canonical,
                'inLanguage' => 'es-DO',
                'description' => $pageDescription,
            ],
            [
                '@type' => 'SoftwareApplication',
                'name' => 'GLP Control',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'inLanguage' => 'es-DO',
                'url' => $canonical,
                'description' => $pageDescription,
                'offers' => collect($plans)->map(fn ($plan) => [
                    '@type' => 'Offer',
                    'name' => $plan['name'],
                    'price' => number_format((float) $plan['price'], 2, '.', ''),
                    'priceCurrency' => 'DOP',
                    'description' => $plan['period'],
                    'url' => isset($plan['code']) ? route('checkout.create', $plan['code']) : $canonical.'#planes',
                ])->values()->all(),
            ],
            [
                '@type' => 'FAQPage',
                'mainEntity' => collect($faqs)->map(fn ($item) => [
                    '@type' => 'Question',
                    'name' => $item[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item[1]],
                ])->values()->all(),
            ],
        ],
    ], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
    </script>
</head>
<body class="lp overflow-x-clip antialiased">
    {{-- Barra superior informativa y de contacto rápido --}}
    <div class="border-b border-white/10 bg-slate-950 px-4 py-2 text-xs text-slate-300">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4">
            <div class="lp-ticker min-w-0 flex-1 overflow-hidden">
                <div class="lp-ticker-track">
                    @for ($copy = 0; $copy < 2; $copy++)
                        <div class="lp-ticker-group" @if ($copy > 0) aria-hidden="true" @endif>
                            @for ($item = 0; $item < 2; $item++)
                                <div class="lp-ticker-item" @if ($copy > 0 || $item > 0) aria-hidden="true" @endif>
                                    <button type="button" class="open-system-updates-btn shrink-0 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-emerald-300 hover:bg-emerald-500/30 transition cursor-pointer" title="Ver novedades v{{ config('app.version') }}">v{{ config('app.version') }}</button>
                                    <span class="whitespace-nowrap font-medium text-slate-300">
                                        Facturación Electrónica e-CF DGII (E31, E32 y E34) y <strong class="font-bold text-white">10% de ahorro</strong> en renovación anual.
                                    </span>
                                    <span class="text-emerald-400/60" aria-hidden="true">•</span>
                                </div>
                            @endfor
                        </div>
                    @endfor
                </div>
            </div>
            <div class="hidden shrink-0 items-center gap-4 font-semibold text-slate-300 md:flex">
                <a href="tel:+18299437780" class="transition hover:text-white">Tel. 829-943-7780</a>
                <span class="h-3.5 w-px bg-white/15" aria-hidden="true"></span>
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="text-emerald-400 transition hover:text-emerald-300">WhatsApp Comercial &rarr;</a>
            </div>
        </div>
    </div>

    {{-- Menú superior principal organizado en 3 zonas: Marca · Navegación · Acciones --}}
    <header class="sticky top-0 z-40 border-b border-white/10 bg-slate-950/95 text-white backdrop-blur-md">
        <div class="relative mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:h-[4.25rem] sm:px-6">
            {{-- Zona 1: Identidad de marca --}}
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2.5 whitespace-nowrap text-lg font-black tracking-tight text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-400">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-blue-600 to-emerald-500 text-white shadow-md shadow-blue-600/30">
                    <x-icon name="tank" class="h-5 w-5" />
                </span>
                <span>GLP <span class="text-emerald-400">CONTROL</span></span>
            </a>

            {{-- Zona 2: Navegación central agrupada --}}
            <nav class="hidden items-center gap-0.5 rounded-full border border-white/10 bg-white/[0.04] p-1 lg:flex xl:gap-1" aria-label="Secciones principales">
                @foreach ($nav as [$href, $label])
                    <a class="whitespace-nowrap rounded-full px-3 py-1.5 text-[13px] font-semibold text-slate-300 transition hover:bg-white/10 hover:text-white xl:px-4 xl:text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-400" href="{{ $href }}">
                        @if ($href === '#facturacion-ecf')
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>
                                <span>{{ $label }}</span>
                            </span>
                        @else
                            {{ $label }}
                        @endif
                    </a>
                @endforeach
            </nav>

            {{-- Zona 3: Acceso de clientes + CTA principal --}}
            <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                @auth
                    <a href="{{ route(auth()->user()->is_master ? 'master.dashboard' : 'dashboard') }}" class="hidden whitespace-nowrap rounded-xl border border-white/15 bg-white/5 px-3.5 py-2 text-sm font-bold text-slate-100 transition hover:border-white/25 hover:bg-white/10 hover:text-white sm:inline-flex focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        Ir a mi panel
                    </a>
                @else
                    <a href="{{ route('login') }}" class="hidden whitespace-nowrap rounded-xl px-3 py-2 text-sm font-bold text-slate-200 transition hover:bg-white/10 hover:text-white sm:inline-flex focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        Iniciar sesión
                    </a>
                @endauth

                <span class="hidden h-5 w-px bg-white/15 sm:block" aria-hidden="true"></span>

                <a href="#demostracion" class="hidden whitespace-nowrap rounded-xl bg-blue-600 px-4 py-2 text-sm font-extrabold text-white shadow-md shadow-blue-600/30 transition hover:bg-blue-500 sm:inline-flex focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-400">
                    Solicitar demostración
                </a>

                {{-- Menú móvil y tablet (< 1024px) anclado exactamente debajo del header --}}
                <details data-lp-menu class="lg:hidden">
                    <summary aria-label="Abrir menú de navegación" class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-white/15 bg-white/5 px-3 py-2 text-xs font-bold text-white transition hover:bg-white/10 sm:text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        <svg class="h-4 w-4 text-emerald-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                        </svg>
                        <span>Menú</span>
                    </summary>

                    <nav class="absolute inset-x-0 top-full z-50 max-h-[calc(100dvh-4.25rem)] overflow-y-auto border-b border-t border-white/10 bg-slate-950 px-4 py-5 shadow-2xl sm:px-6" aria-label="Secciones móviles">
                        <p class="px-3 text-[11px] font-extrabold uppercase tracking-widest text-slate-500">Secciones</p>
                        <div class="mt-2 divide-y divide-white/5 rounded-2xl border border-white/10 bg-white/[0.03]">
                            @foreach ($nav as [$href, $label])
                                <a class="flex items-center justify-between px-4 py-3 text-sm font-semibold text-slate-100 transition hover:bg-white/10 hover:text-emerald-400" href="{{ $href }}">
                                    <span>{{ $label }}</span>
                                    <span class="text-slate-500" aria-hidden="true">&rarr;</span>
                                </a>
                            @endforeach
                        </div>

                        <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
                            <a class="rounded-xl bg-blue-600 px-4 py-3 text-center text-sm font-extrabold text-white shadow-lg shadow-blue-600/25 transition hover:bg-blue-500" href="#planes">Ver planes y precios</a>
                            <a class="rounded-xl bg-emerald-600 px-4 py-3 text-center text-sm font-extrabold text-white shadow-lg shadow-emerald-600/25 transition hover:bg-emerald-500" href="#demostracion">Solicitar demostración</a>
                        </div>

                        <div class="mt-3 border-t border-white/10 pt-3">
                            @auth
                                <a href="{{ route(auth()->user()->is_master ? 'master.dashboard' : 'dashboard') }}" class="block rounded-xl border border-white/15 bg-white/5 px-4 py-2.5 text-center text-sm font-bold text-white transition hover:bg-white/10">Ir a mi panel</a>
                            @else
                                <a href="{{ route('login') }}" class="block rounded-xl border border-white/15 bg-white/5 px-4 py-2.5 text-center text-sm font-bold text-white transition hover:bg-white/10">Iniciar sesión de clientes</a>
                            @endauth
                        </div>
                    </nav>
                </details>
            </div>
        </div>
    </header>

    @include('components.pwa-install')

    <main>
        {{-- HERO COMERCIAL DE ALTA CONVERSIÓN --}}
        <section class="lp-hero text-white">
            <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-14 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:py-22">
                <div class="landing-reveal">
                    <div class="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-3.5 py-1.5 text-xs font-bold text-emerald-300">
                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                        <span>Software para envasadoras de GLP · República Dominicana</span>
                    </div>

                    <h1 class="mt-5 max-w-xl text-4xl font-extrabold leading-[1.06] tracking-tight sm:text-5xl lg:text-[3.35rem]">
                        Controla tu estación de GLP desde un solo lugar.
                    </h1>

                    <p class="mt-5 max-w-xl text-base leading-7 text-slate-300 sm:text-lg">
                        Controle cada galón despachado, cuadre turnos sin diferencias, supervise tanques y mangueras en tiempo real y emita Comprobantes Fiscales Electrónicos (e-CF) desde cualquier computadora, tableta o teléfono.
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        <a href="#planes" class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-6 py-3.5 text-center text-sm font-extrabold text-white shadow-xl shadow-blue-600/30 transition hover:bg-blue-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-400">
                            <span>Ver planes y precios</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        <a href="#demostracion" class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-6 py-3.5 text-center text-sm font-extrabold text-white shadow-xl shadow-emerald-600/25 transition hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-400">
                            <span>Solicitar demostración</span>
                        </a>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-semibold text-slate-300">
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 text-emerald-400 transition hover:text-emerald-300">
                            <span>✓ Atención directa por WhatsApp</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        <span class="text-slate-500">•</span>
                        <span>Licencias en pesos dominicanos (RD$)</span>
                    </div>

                    <ul class="mt-8 grid gap-3 border-t border-white/10 pt-7 text-sm font-medium text-slate-200 sm:grid-cols-2">
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-emerald-500/20 text-xs font-black text-emerald-400">✓</span>
                            <span>Ventas, mangueras y tanque en un mismo registro</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-emerald-500/20 text-xs font-black text-emerald-400">✓</span>
                            <span>Facturación Electrónica e-CF DGII (E31, E32 y E34)</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-emerald-500/20 text-xs font-black text-emerald-400">✓</span>
                            <span>Cierre de turno cuadrado por método de pago</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-emerald-500/20 text-xs font-black text-emerald-400">✓</span>
                            <span>Permisos por empleado, 2FA y auditoría completa</span>
                        </li>
                    </ul>
                </div>

                {{-- Vista previa del sistema con la identidad visual real de GLP Control --}}
                <figure class="lp-shell landing-reveal landing-reveal-delay overflow-hidden rounded-3xl border border-white/15 bg-white text-slate-900">
                    <figcaption class="flex items-center justify-between gap-3 border-b border-slate-200 bg-slate-100 px-4 py-3 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                        <span class="flex items-center gap-2">
                            <span class="flex gap-1.5" aria-hidden="true">
                                <span class="h-2.5 w-2.5 rounded-full bg-red-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                            </span>
                            <span>Demostración visual</span>
                        </span>
                        <span class="rounded-md bg-white px-2 py-0.5 text-[10px] font-semibold normal-case tracking-normal text-slate-500 shadow-2xs">Vista ilustrativa del entorno</span>
                    </figcaption>

                    <div class="grid sm:grid-cols-[10.5rem_minmax(0,1fr)]">
                        <aside class="hidden bg-slate-950 p-3.5 text-slate-300 sm:block">
                            <p class="px-2 pb-3 text-xs font-black tracking-tight text-white">GLP <span class="text-emerald-400">CONTROL</span></p>
                            <ul class="space-y-1 text-xs font-semibold">
                                @foreach ($modules as $module)
                                    <li class="rounded-xl px-2.5 py-2 {{ $module === 'Punto de venta' ? 'bg-blue-600 font-bold text-white shadow-md shadow-blue-950/40' : 'text-slate-400' }}">{{ $module }}</li>
                                @endforeach
                            </ul>
                        </aside>

                        <div class="min-w-0 bg-slate-50 p-4 sm:p-5">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-[11px] font-extrabold uppercase tracking-wider text-blue-600">Operación en pista</p>
                                    <p class="text-lg font-extrabold tracking-tight text-slate-900">Punto de venta y despacho</p>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700">Turno abierto</span>
                                    <span class="rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-bold text-blue-700">e-CF DGII</span>
                                </div>
                            </div>

                            <div class="mt-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_10rem]">
                                <div class="space-y-2.5">
                                    <div class="rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 shadow-2xs">
                                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Isla y dispensador</p>
                                        <p class="mt-0.5 text-sm font-bold text-slate-900">Manguera activa · Operador asignado</p>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2.5">
                                        <div class="rounded-2xl border border-blue-200 bg-blue-50/70 px-3 py-2.5">
                                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-blue-700">Modalidad</p>
                                            <p class="mt-0.5 text-sm font-extrabold text-slate-900">Monto o Galones</p>
                                        </div>
                                        <div class="rounded-2xl border border-slate-200 bg-white px-3 py-2.5">
                                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Comprobante</p>
                                            <p class="mt-0.5 text-sm font-bold text-slate-800">E31 / E32 + QR</p>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap gap-1.5 pt-1">
                                        @foreach (['Efectivo', 'Tarjeta', 'Transferencia', 'Crédito RNC'] as $method)
                                            <span class="rounded-xl px-2.5 py-1 text-[11px] font-bold {{ $method === 'Efectivo' ? 'bg-blue-600 text-white shadow-xs' : 'border border-slate-200 bg-white text-slate-600' }}">{{ $method }}</span>
                                        @endforeach
                                    </div>

                                    <div class="pt-1">
                                        <span class="block w-full rounded-xl bg-emerald-600 px-3 py-2 text-center text-xs font-extrabold text-white shadow-sm">Registrar despacho e imprimir ticket</span>
                                    </div>
                                </div>

                                <div class="flex flex-col justify-between rounded-2xl bg-slate-950 p-3.5 text-white">
                                    <div>
                                        <div class="flex items-center justify-between">
                                            <p class="text-[11px] font-bold text-slate-300">Tanque principal</p>
                                            <span class="rounded-md bg-emerald-500/20 px-1.5 py-0.5 text-[10px] font-bold text-emerald-300">Óptimo</span>
                                        </div>
                                        <p class="mt-1.5 text-sm font-extrabold text-white">Aforo monitoreado</p>
                                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/10">
                                            <div class="h-full w-2/3 rounded-full bg-gradient-to-r from-blue-500 to-emerald-400"></div>
                                        </div>
                                    </div>
                                    <p class="mt-4 text-[11px] leading-4 text-slate-400">Concilia compras, ventas por manguera y lectura física del tanque en cada turno.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </figure>
            </div>
        </section>

        {{-- FRANJA DE FLUJO DIARIO EN LA ESTACIÓN --}}
        <section class="border-b border-slate-200 bg-white" aria-label="Control operativo durante toda la jornada">
            <div class="mx-auto grid max-w-6xl divide-y divide-slate-200 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                <article class="px-6 py-8">
                    <span class="inline-flex rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-extrabold uppercase tracking-wider text-blue-700">1. Apertura de jornada</span>
                    <h2 class="mt-3 text-lg font-extrabold tracking-tight text-slate-900">Tanques, aforo y precios listos</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Verifique existencia, reserva mínima, calibración del tanque y disponibilidad de cada dispensador antes de iniciar ventas.</p>
                </article>
                <article class="px-6 py-8">
                    <span class="inline-flex rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-extrabold uppercase tracking-wider text-emerald-700">2. Despacho en pista</span>
                    <h2 class="mt-3 text-lg font-extrabold tracking-tight text-slate-900">Ventas rápidas y facturación e-CF</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Cada venta registra manguera, operador, galones, forma de pago y comprobante electrónico o ticket con código QR.</p>
                </article>
                <article class="px-6 py-8">
                    <span class="inline-flex rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-extrabold uppercase tracking-wider text-amber-800">3. Cierre y gerencia</span>
                    <h2 class="mt-3 text-lg font-extrabold tracking-tight text-slate-900">Cuadre exacto y cuentas al día</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Cierre caja por método de pago, controle créditos por cobrar y audite cualquier ajuste desde su celular o PC.</p>
                </article>
            </div>
        </section>

        {{-- PROBLEMAS QUE RESUELVE (ORIENTADO A CONVERSIÓN) --}}
        <section id="problemas" class="scroll-mt-20 mx-auto grid max-w-6xl gap-10 px-4 py-20 sm:px-6 lg:grid-cols-[0.88fr_1.12fr] lg:gap-14">
            <div class="lg:sticky lg:top-24 lg:self-start">
                <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-600">Rentabilidad y orden operativo</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">Elimine las fugas administrativas que frenan su estación.</h2>
                <p class="mt-4 text-sm leading-7 text-slate-600">
                    Cuando las ventas en pista, las descargas de gas y los créditos se anotan por separado, aparecen diferencias difíciles de explicar. GLP Control conecta toda la estación bajo reglas claras.
                </p>

                <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                    <a href="#planes" class="inline-flex items-center justify-center rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        Elegir mi plan
                    </a>
                    <a href="#demostracion" class="inline-flex items-center justify-center rounded-xl bg-emerald-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-600/20 transition hover:bg-emerald-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                        Solicitar demostración
                    </a>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($problems as $problem)
                    <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-xs transition hover:border-blue-200 hover:shadow-md">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-blue-50 text-xs font-black text-blue-700">0{{ $loop->iteration }}</span>
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">Resuelto en GLP Control</span>
                        </div>
                        <h3 class="mt-4 text-base font-extrabold tracking-tight text-slate-900">{{ $problem['title'] }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $problem['detail'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- ECOSISTEMA DE MÓDULOS --}}
        <section id="funcionalidades" class="scroll-mt-20 border-y border-slate-200 bg-white py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                    <div class="max-w-2xl">
                        <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-600">Módulos integrados</p>
                        <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">Todo lo que su envasadora necesita en una sola plataforma.</h2>
                    </div>
                    <a href="#planes" class="inline-flex w-fit items-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm font-bold text-blue-700 transition hover:bg-blue-600 hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        <span>Comparar planes disponibles</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>

                <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($services as $service)
                        @php
                            $isHighlighted = $loop->index < 2;
                        @endphp
                        <article class="flex flex-col rounded-3xl border p-6 transition hover:-translate-y-0.5 hover:shadow-lg {{ $isHighlighted ? 'border-blue-200 bg-gradient-to-b from-blue-50/60 to-white' : 'border-slate-200 bg-slate-50/70' }}">
                            <div class="flex items-center justify-between gap-3">
                                <span class="grid h-11 w-11 place-items-center rounded-2xl {{ $isHighlighted ? 'bg-blue-600 text-white shadow-md shadow-blue-600/25' : 'bg-white text-blue-600 ring-1 ring-slate-200' }}">
                                    <x-icon :name="$service['icon']" class="h-5 w-5" />
                                </span>
                                @if ($loop->index === 1)
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-extrabold text-emerald-800">Normativa DGII</span>
                                @endif
                            </div>
                            <h3 class="mt-5 text-lg font-extrabold tracking-tight text-slate-900">{{ $service['name'] }}</h3>
                            <p class="mt-2 flex-1 text-sm leading-6 text-slate-600">{{ $service['description'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- SECCIÓN DESTACADA: FACTURACIÓN ELECTRÓNICA e-CF DGII + SEGURIDAD --}}
        <section id="facturacion-ecf" class="scroll-mt-20 py-16 sm:py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="lp-spotlight overflow-hidden rounded-[2rem] border border-slate-800 p-7 text-white shadow-2xl sm:p-10 lg:p-12">
                    <div class="grid items-center gap-10 lg:grid-cols-[1.1fr_0.9fr]">
                        <div>
                            <span class="inline-flex items-center gap-2 rounded-full border border-blue-400/30 bg-blue-500/15 px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-blue-300">
                                Cumplimiento fiscal y blindaje empresarial
                            </span>
                            <h2 class="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl">
                                Listo para Facturación Electrónica e-CF ante la DGII y operación multiplataforma.
                            </h2>
                            <p class="mt-4 text-sm leading-7 text-slate-300 sm:text-base">
                                Modernice la facturación de su estación sin depender de programas externos desconectados de la pista. Emita comprobantes electrónicos directamente desde sus ventas y mantenga el control de su cuota mensual.
                            </p>

                            <div class="mt-7 grid gap-4 sm:grid-cols-2">
                                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                    <p class="text-sm font-extrabold text-emerald-400">Comprobantes E31, E32 y E34</p>
                                    <p class="mt-1 text-xs leading-5 text-slate-300">Crédito fiscal, consumo y notas de crédito electrónicas con firma `.p12` y código QR verificable.</p>
                                </div>
                                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                    <p class="text-sm font-extrabold text-blue-300">Consulta de RNC y Cédula</p>
                                    <p class="mt-1 text-xs leading-5 text-slate-300">Autocompletado de razón social para agilizar despachos corporativos y ventas a crédito.</p>
                                </div>
                                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                    <p class="text-sm font-extrabold text-amber-300">Seguridad 2FA y Auditoría</p>
                                    <p class="mt-1 text-xs leading-5 text-slate-300">Doble factor con recordatorio por 30 días y registro inmutable de cada acción crítica.</p>
                                </div>
                                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                    <p class="text-sm font-extrabold text-emerald-400">PWA Móvil, Tablet y PC</p>
                                    <p class="mt-1 text-xs leading-5 text-slate-300">Interfaz rápida e instalable adaptada a pantallas táctiles de punto de venta y celulares.</p>
                                </div>
                            </div>

                            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                                <a href="#planes" class="inline-flex items-center justify-center rounded-xl bg-blue-600 px-6 py-3.5 text-sm font-extrabold text-white shadow-lg shadow-blue-600/30 transition hover:bg-blue-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-400">
                                    Contratar licencia ahora
                                </a>
                                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center rounded-xl bg-emerald-500 px-6 py-3.5 text-sm font-extrabold text-slate-950 shadow-lg shadow-emerald-500/25 transition hover:bg-emerald-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300">
                                    Consultar sobre e-CF por WhatsApp
                                </a>
                            </div>
                        </div>

                        <div class="rounded-3xl border border-white/10 bg-slate-900/90 p-6">
                            <div class="flex items-center justify-between border-b border-white/10 pb-4">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Flujo fiscal integrado</p>
                                    <p class="mt-0.5 text-base font-extrabold text-white">Del despacho al comprobante</p>
                                </div>
                                <span class="rounded-full bg-emerald-500/20 px-3 py-1 text-xs font-bold text-emerald-300">Automatizado</span>
                            </div>
                            <ol class="mt-5 space-y-4 text-sm">
                                <li class="flex gap-3.5">
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-blue-600 text-xs font-black text-white">1</span>
                                    <div>
                                        <p class="font-bold text-white">Cargue su certificado digital (.p12)</p>
                                        <p class="mt-0.5 text-xs leading-5 text-slate-400">Resguardo cifrado para firmar los comprobantes de su razón social.</p>
                                    </div>
                                </li>
                                <li class="flex gap-3.5">
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-blue-600 text-xs font-black text-white">2</span>
                                    <div>
                                        <p class="font-bold text-white">Facture en pista o administración</p>
                                        <p class="mt-0.5 text-xs leading-5 text-slate-400">Seleccione E31 o E32 al registrar la venta con validación instantánea del RNC.</p>
                                    </div>
                                </li>
                                <li class="flex gap-3.5">
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-emerald-600 text-xs font-black text-white">3</span>
                                    <div>
                                        <p class="font-bold text-white">Entregue ticket con QR y monitoree su cuota</p>
                                        <p class="mt-0.5 text-xs leading-5 text-slate-400">Visualice el estatus DGII y controle los comprobantes incluidos en su plan.</p>
                                    </div>
                                </li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- CÓMO EMPEZAR EN 3 PASOS --}}
        <section id="como-funciona" class="scroll-mt-20 mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <div class="text-center">
                <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-600">Puesta en marcha rápida</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">Cómo contratar y activar su estación en 3 pasos</h2>
                <p class="mx-auto mt-3 max-w-2xl text-sm leading-6 text-slate-600">Un proceso comercial transparente, con validación fiscal de su empresa y acompañamiento para salir en vivo con orden.</p>
            </div>

            <ol class="mt-10 grid gap-5 lg:grid-cols-3">
                @foreach ($steps as $step)
                    <li class="relative rounded-3xl border border-slate-200 bg-white p-7 shadow-xs">
                        <div class="flex items-center justify-between">
                            <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-600 text-base font-black text-white shadow-md shadow-blue-600/25">0{{ $loop->iteration }}</span>
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Paso {{ $loop->iteration }}</span>
                        </div>
                        <h3 class="mt-5 text-xl font-extrabold tracking-tight text-slate-900">{{ $step['title'] }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $step['detail'] }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- PLANES Y PRECIOS (ALTA CONVERSIÓN CON BOTONES DE PALETA DEL SISTEMA) --}}
        <section id="planes" class="scroll-mt-20 border-t border-slate-200 bg-gradient-to-b from-white via-slate-50 to-blue-50/40 py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                    <div class="max-w-2xl">
                        <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-600">Planes en pesos dominicanos</p>
                        <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">Invierta en el plan que se ajusta al tamaño de su operación.</h2>
                        <p class="mt-3 text-sm leading-7 text-slate-600">Precios claros según usuarios y estaciones. Seleccione su plan para crear su orden en línea; la licencia queda activa tras verificar el pago.</p>
                    </div>
                    <div class="inline-flex items-center gap-2 self-start rounded-2xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-extrabold text-amber-900 lg:self-auto">
                        <span class="rounded-md bg-amber-400 px-2 py-0.5 text-[11px] font-black text-slate-950">-10% ANUAL</span>
                        <span>Ahorre 10% al renovar por año completo</span>
                    </div>
                </div>

                <div class="mt-12 grid items-stretch gap-6 lg:grid-cols-3 lg:items-end">
                    @foreach ($plans as $plan)
                        @php $featured = (bool) ($plan['featured'] ?? false); @endphp
                        <article class="flex flex-col rounded-3xl p-6 transition sm:p-7 {{ $featured ? 'order-first bg-slate-950 text-white shadow-2xl shadow-blue-950/25 ring-2 ring-blue-500 lg:order-none lg:-translate-y-3 lg:p-8' : 'border border-slate-200 bg-white text-slate-900 shadow-sm hover:border-blue-300 hover:shadow-xl' }}">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="text-xl font-extrabold">{{ $plan['name'] }}</h3>
                                @if ($featured)
                                    <span class="rounded-full bg-amber-400 px-3 py-1 text-[11px] font-black uppercase tracking-wider text-slate-950">Más elegido</span>
                                @endif
                            </div>

                            <p class="mt-3 text-sm leading-6 {{ $featured ? 'text-slate-300' : 'text-slate-600' }}">{{ $plan['description'] }}</p>

                            <div class="mt-6 border-y {{ $featured ? 'border-white/10' : 'border-slate-100' }} py-5">
                                <p class="{{ $featured ? 'text-white' : 'text-slate-950' }}">
                                    <span class="align-top text-sm font-extrabold">RD$</span>
                                    <span class="text-5xl font-black tracking-tight">{{ number_format($plan['price']) }}</span>
                                </p>
                                <p class="mt-1 text-sm font-medium {{ $featured ? 'text-slate-300' : 'text-slate-500' }}">{{ $plan['period'] }}</p>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-2 text-xs font-bold">
                                <span class="rounded-xl px-3 py-1.5 {{ $featured ? 'bg-white/10 text-emerald-300' : 'bg-blue-50 text-blue-700' }}">Hasta {{ $plan['users'] }} usuarios</span>
                                <span class="rounded-xl px-3 py-1.5 {{ $featured ? 'bg-white/10 text-blue-200' : 'bg-emerald-50 text-emerald-700' }}">{{ $plan['stations'] }}</span>
                                @if (!empty($plan['max_fiscal_invoices']))
                                    <span class="rounded-xl px-3 py-1.5 {{ $featured ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-100 text-slate-700' }}">{{ number_format((int) $plan['max_fiscal_invoices']) }} e-CF incluidos</span>
                                @endif
                            </div>

                            <ul class="mt-6 flex-1 space-y-3 text-sm {{ $featured ? 'text-slate-200' : 'text-slate-700' }}">
                                @foreach ($plan['features'] as $feature)
                                    <li class="flex items-start gap-2.5">
                                        <span class="mt-0.5 font-black {{ $featured ? 'text-emerald-400' : 'text-emerald-600' }}" aria-hidden="true">✓</span>
                                        <span>{{ $feature }}</span>
                                    </li>
                                @endforeach
                            </ul>

                            <a href="{{ isset($plan['code']) ? route('checkout.create', $plan['code']) : route('login') }}" class="mt-8 inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-center text-sm font-extrabold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 {{ $featured ? 'bg-gradient-to-r from-blue-600 to-emerald-500 text-white shadow-lg shadow-blue-600/30 hover:from-blue-500 hover:to-emerald-400 focus-visible:outline-emerald-400' : 'bg-blue-600 text-white shadow-lg shadow-blue-600/20 hover:bg-blue-700 focus-visible:outline-blue-600' }}">
                                <span>Contratar este plan</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        </article>
                    @endforeach
                </div>

                <div class="mt-8 flex flex-col items-start justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 sm:flex-row sm:items-center">
                    <p class="text-xs leading-5 text-slate-500 sm:text-sm">
                        Precios expresados en pesos dominicanos (RD$). Impuestos no incluidos. ¿Opera una red mayor o necesita atención personalizada antes de comprar?
                    </p>
                    <a href="#demostracion" class="shrink-0 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-extrabold text-white shadow-sm transition hover:bg-emerald-700 sm:text-sm">
                        Hablar con un asesor
                    </a>
                </div>
            </div>
        </section>

        {{-- BENEFICIOS PARA LA GERENCIA Y CONSIDERACIONES --}}
        <section id="beneficios" class="scroll-mt-20 bg-white py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="max-w-2xl">
                    <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-600">Ventajas competitivas</p>
                    <h2 class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">Por qué dueños y administradores eligen GLP Control.</h2>
                    <p class="mt-3 text-sm leading-7 text-slate-600">Diseñado específicamente para la realidad operativa, contable y fiscal de las estaciones de GLP en República Dominicana.</p>
                </div>

                <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($advantages as $advantage)
                        <li class="rounded-3xl border border-slate-200 bg-slate-50/70 p-6">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-100 text-xs font-black text-emerald-700">✓</span>
                            <p class="mt-4 text-base font-bold leading-6 text-slate-900">{{ $advantage }}</p>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-8 rounded-3xl border border-slate-200 bg-slate-50 p-6 sm:p-8">
                    <h3 class="text-base font-extrabold tracking-tight text-slate-900">Transparencia antes de contratar</h3>
                    <ul class="mt-4 grid gap-3 text-sm leading-6 text-slate-600 md:grid-cols-2">
                        @foreach ($considerations as $consideration)
                            <li class="flex items-start gap-2">
                                <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-600"></span>
                                <span>{{ $consideration }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>

        {{-- CAPTACIÓN DE CLIENTES / SOLICITUD DE DEMOSTRACIÓN --}}
        <section id="demostracion" class="scroll-mt-20 lp-hero py-20 text-white">
            <div class="mx-auto grid max-w-6xl items-start gap-10 px-4 sm:px-6 lg:grid-cols-[0.92fr_1.08fr]">
                <div class="lg:pt-3">
                    <span class="inline-flex rounded-full border border-emerald-400/30 bg-emerald-500/10 px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-emerald-300">Asesoría y demostración guiada</span>
                    <h2 class="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl">¿Desea ver GLP Control funcionando antes de contratar?</h2>
                    <p class="mt-4 text-sm leading-7 text-slate-300 sm:text-base">
                        Déjenos sus datos de contacto y un especialista le mostrará cómo registrar despachos, cuadrar turnos, controlar el tanque y emitir comprobantes electrónicos según su estación.
                    </p>

                    <ol class="mt-8 space-y-4 text-sm leading-6 text-slate-200">
                        <li class="flex gap-3.5">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-blue-600 text-xs font-black text-white">1</span>
                            <span>Evaluamos cantidad de dispensadores, usuarios y estaciones que maneja.</span>
                        </li>
                        <li class="flex gap-3.5">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-blue-600 text-xs font-black text-white">2</span>
                            <span>Realizamos un recorrido práctico por punto de venta, inventario, caja y e-CF.</span>
                        </li>
                        <li class="flex gap-3.5">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-emerald-600 text-xs font-black text-white">3</span>
                            <span>Le recomendamos el plan exacto para activar su empresa sin costos ocultos.</span>
                        </li>
                    </ol>

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-500 px-5 py-3.5 text-sm font-extrabold text-slate-950 shadow-lg shadow-emerald-500/25 transition hover:bg-emerald-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                            <span>Escribir por WhatsApp</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        <a href="tel:+18299437780" class="inline-flex items-center justify-center rounded-xl border border-white/20 bg-white/10 px-5 py-3.5 text-sm font-bold text-white transition hover:bg-white/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                            Llamar al 829-943-7780
                        </a>
                    </div>
                </div>

                <form data-demo-form method="post" action="{{ route('demo.store') }}" class="rounded-3xl border border-white/10 bg-white p-6 text-slate-900 shadow-2xl shadow-slate-950/40 sm:p-8">
                    @csrf
                    <div class="sr-only" aria-hidden="true">
                        <label for="website">Sitio web</label>
                        <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-xl font-extrabold tracking-tight text-slate-950 sm:text-2xl">Solicitar demostración</h3>
                        <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">Sin compromiso</span>
                    </div>
                    <p class="mt-1.5 text-sm text-slate-500">Complete sus datos y nos comunicaremos por teléfono, WhatsApp o correo.</p>

                    @if (session('demo_status'))
                        <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm font-semibold text-emerald-900" role="status">{{ session('demo_status') }}</p>
                    @endif
                    @if ($errors->any())
                        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
                    @endif

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-semibold text-slate-700">Nombre y apellido
                            <input name="contact_name" value="{{ old('contact_name') }}" required maxlength="120" autocomplete="name" placeholder="Ej. Carlos Méndez" class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-normal focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        </label>
                        <label class="text-sm font-semibold text-slate-700">Empresa o envasadora
                            <input name="company_name" value="{{ old('company_name') }}" required maxlength="160" autocomplete="organization" placeholder="Ej. Envasadora del Cibao" class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-normal focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        </label>
                        <label class="text-sm font-semibold text-slate-700">Teléfono o WhatsApp
                            <input name="phone" value="{{ old('phone') }}" required maxlength="40" autocomplete="tel" inputmode="tel" placeholder="809-555-0101" class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-normal focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        </label>
                        <label class="text-sm font-semibold text-slate-700">Correo electrónico
                            <input name="email" type="email" value="{{ old('email') }}" required maxlength="160" autocomplete="email" placeholder="gerencia@suestacion.com" class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-normal focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        </label>
                    </div>

                    <label class="mt-4 block text-sm font-semibold text-slate-700">¿Cuántas estaciones o mangueras desea controlar? <span class="font-normal text-slate-400">(opcional)</span>
                        <textarea name="message" maxlength="1000" rows="3" placeholder="Cuéntenos brevemente qué desea mejorar en su operación..." class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-normal focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">{{ old('message') }}</textarea>
                    </label>

                    <label class="mt-4 flex items-start gap-2.5 rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600">
                        <input type="checkbox" name="privacy" value="1" required class="mt-0.5 rounded border-slate-300 text-blue-600" @checked(old('privacy'))>
                        <span>Autorizo el contacto comercial sobre GLP Control conforme a la <a class="font-bold text-blue-700 underline" href="{{ route('legal.privacy') }}">política de privacidad</a>.</span>
                    </label>

                    <button type="submit" class="mt-5 w-full cursor-pointer rounded-xl bg-blue-600 px-5 py-4 text-sm font-extrabold text-white shadow-lg shadow-blue-600/25 transition hover:bg-blue-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
                        Solicitar mi demostración ahora
                    </button>
                </form>
            </div>
        </section>

        {{-- PREGUNTAS FRECUENTES --}}
        <section id="preguntas" class="lp-faq scroll-mt-20 mx-auto max-w-4xl px-4 py-20 sm:px-6">
            <div class="text-center">
                <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-600">Resuelva sus dudas</p>
                <h2 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">Preguntas frecuentes</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600">Respuestas claras sobre licencias, facturación electrónica, permisos y soporte.</p>
            </div>

            <div class="mt-10 space-y-3">
                @foreach ($faqs as $faq)
                    <details class="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-2xs transition hover:border-blue-200">
                        <summary class="cursor-pointer font-bold text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">{{ $faq[0] }}</summary>
                        <p class="mt-3 text-sm leading-6 text-slate-600">{{ $faq[1] }}</p>
                    </details>
                @endforeach
            </div>

            {{-- Cierre de conversión final --}}
            <div class="mt-12 flex flex-col items-center justify-between gap-5 rounded-3xl bg-slate-950 p-7 text-center text-white shadow-xl sm:flex-row sm:p-9 sm:text-left">
                <div>
                    <h3 class="text-xl font-extrabold">¿Listo para profesionalizar su estación de GLP?</h3>
                    <p class="mt-1 text-sm text-slate-300">Contrate su licencia hoy mismo o agende una demostración personalizada.</p>
                </div>
                <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                    <a href="#planes" class="rounded-xl bg-blue-600 px-5 py-3 text-center text-sm font-extrabold text-white shadow-lg shadow-blue-600/30 transition hover:bg-blue-500">Ver planes</a>
                    <a href="#demostracion" class="rounded-xl bg-emerald-600 px-5 py-3 text-center text-sm font-extrabold text-white shadow-lg shadow-emerald-600/25 transition hover:bg-emerald-500">Solicitar demo</a>
                </div>
            </div>
        </section>
    </main>

    {{-- PIE DE PÁGINA CORPORATIVO --}}
    <footer class="border-t border-white/10 bg-slate-950 text-slate-300">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-[1.3fr_.85fr_.85fr]">
            <div>
                <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-xl font-black tracking-tight text-white">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-blue-600 to-emerald-500 text-white">
                        <x-icon name="tank" class="h-4 w-4" />
                    </span>
                    <span>GLP <span class="text-emerald-400">CONTROL</span></span>
                </a>
                <p class="mt-3 max-w-sm text-sm leading-6 text-slate-400">Software especializado para la administración operativa, comercial y fiscal de estaciones de GLP en República Dominicana.</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a class="inline-flex items-center rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-extrabold text-white transition hover:bg-emerald-500" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer">WhatsApp Comercial</a>
                    <a class="inline-flex items-center rounded-xl border border-white/15 bg-white/5 px-3.5 py-2 text-xs font-bold text-white transition hover:bg-white/10" href="tel:+18299437780">829-943-7780</a>
                </div>
            </div>

            <nav class="text-sm" aria-label="Información comercial">
                <p class="font-extrabold text-white">Plataforma y Ventas</p>
                <a class="mt-3 block text-slate-400 transition hover:text-emerald-400" href="#funcionalidades">Módulos del sistema</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="#facturacion-ecf">Facturación e-CF DGII</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="#planes">Planes y precios</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="#demostracion">Solicitar demostración</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="{{ route('login') }}">Iniciar sesión clientes</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="{{ $manualUrl }}" target="_blank" rel="noopener noreferrer">Manual de usuario (PDF)</a>
                <button type="button" class="open-system-updates-btn mt-2 block text-left text-slate-400 transition hover:text-emerald-400 cursor-pointer">Novedades y Actualizaciones</button>
            </nav>

            <nav class="text-sm" aria-label="Información legal">
                <p class="font-extrabold text-white">Marco Legal y Seguridad</p>
                <a class="mt-3 block text-slate-400 transition hover:text-emerald-400" href="{{ route('legal.privacy') }}">Política de privacidad</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="{{ route('legal.terms') }}">Términos y condiciones</a>
                <a class="mt-2 block text-slate-400 transition hover:text-emerald-400" href="{{ route('legal.security') }}">Política de seguridad</a>
            </nav>
        </div>

        <div class="border-t border-white/10 px-4 py-4 text-center text-xs text-slate-500">
            © {{ now()->year }} GLP Control · Todos los derechos reservados · República Dominicana
        </div>
    </footer>

    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="fixed bottom-5 right-5 z-30 hidden items-center gap-2 rounded-full bg-emerald-500 px-4 py-3 text-sm font-extrabold text-slate-950 shadow-xl shadow-emerald-950/30 transition hover:bg-emerald-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 xl:inline-flex">
        <span>Ventas WhatsApp</span>
    </a>

    <script nonce="{{ $cspNonce ?? '' }}">
        document.addEventListener('DOMContentLoaded', function () {
            var form = document.querySelector('[data-demo-form]');
            if (form) {
                form.addEventListener('submit', function (event) {
                    var button = form.querySelector('[type="submit"]');
                    if (!button || button.getAttribute('aria-disabled') === 'true') {
                        event.preventDefault();
                        return;
                    }
                    button.setAttribute('aria-disabled', 'true');
                    button.textContent = 'Enviando solicitud…';
                });
            }
            var mobileMenu = document.querySelector('[data-lp-menu]');
            if (mobileMenu) {
                mobileMenu.querySelectorAll('a').forEach(function (link) {
                    link.addEventListener('click', function () {
                        mobileMenu.removeAttribute('open');
                    });
                });
                document.addEventListener('click', function (event) {
                    if (mobileMenu.hasAttribute('open') && !mobileMenu.contains(event.target)) {
                        mobileMenu.removeAttribute('open');
                    }
                });
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape' && mobileMenu.hasAttribute('open')) {
                        mobileMenu.removeAttribute('open');
                    }
                });
            }
        });
    </script>
    @include('components.system-updates-modal', ['autoOpen' => false])
</body>
</html>
