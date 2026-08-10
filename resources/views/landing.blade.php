@php($manualUrl = 'https://glpcontrol.funtrekrd.com/MANUAL_USUARIO_GLP_CONTROL_PREMIUM.pdf')
<!doctype html>
<html lang="es" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="GLP Control: plataforma para ventas, inventario, caja, facturación, mantenimiento, usuarios y licencias de estaciones de GLP.">
    <title>GLP Control · Gestión integral para estaciones de GLP</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gradient-to-b from-slate-50 via-blue-50/40 to-slate-100 text-slate-900 antialiased">
    <header class="sticky top-0 z-40 border-b border-white/10 bg-gradient-to-r from-slate-950/95 via-slate-900/95 to-blue-950/95 shadow-lg shadow-slate-950/10 backdrop-blur-xl">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-5 px-5 py-4 lg:px-8">
            <a href="{{ route('home') }}" class="text-xl font-black tracking-tight text-white">GLP <span class="text-emerald-400">CONTROL</span></a>
            <div class="flex items-center gap-2 sm:gap-3">
                <a href="{{ $manualUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 rounded-xl border border-emerald-300/30 bg-emerald-400/10 px-3 py-2.5 text-xs font-black text-emerald-200 transition hover:-translate-y-0.5 hover:bg-emerald-400/20 sm:px-4 sm:text-sm" aria-label="Abrir manual de usuario">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3h9l3 3v15H6V3Zm9 0v4h4M9 12h6m-6 4h4"/></svg>
                <span>Manual de usuario</span>
                </a>
            @auth
                <a href="{{ route(auth()->user()->is_master ? 'master.dashboard' : 'dashboard') }}" class="rounded-xl bg-white px-5 py-2.5 text-sm font-black text-slate-950 shadow-lg shadow-slate-950/20 transition hover:-translate-y-0.5 hover:bg-emerald-50">Ir a mi panel</a>
            @else
                <a href="{{ route('login') }}" class="rounded-xl bg-white px-5 py-2.5 text-sm font-black text-slate-950 shadow-lg shadow-slate-950/20 transition hover:-translate-y-0.5 hover:bg-emerald-50">Iniciar sesión</a>
            @endauth
            </div>
        </div>
    </header>

    <main>
        <section class="relative overflow-hidden bg-slate-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_20%_20%,rgba(37,99,235,.35),transparent_35%),radial-gradient(circle_at_80%_70%,rgba(16,185,129,.2),transparent_32%)]"></div>
            <div class="relative mx-auto grid max-w-7xl gap-14 px-5 py-20 lg:grid-cols-[1.05fr_.95fr] lg:items-center lg:px-8 lg:py-28">
                <div>
                    <span class="inline-flex rounded-full border border-blue-400/30 bg-blue-400/10 px-4 py-2 text-xs font-black uppercase tracking-[0.2em] text-blue-300">Software comercial para estaciones de GLP</span>
                    <h1 class="mt-7 max-w-3xl text-5xl font-black leading-[1.02] tracking-[-0.05em] sm:text-6xl">Controle cada galón, cada venta y cada decisión.</h1>
                    <p class="mt-6 max-w-2xl text-lg leading-8 text-slate-300">GLP Control reúne la operación completa de su estación: ventas, tanques, dispensadores, compras, caja, facturación, mantenimiento, reportes y seguridad.</p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <a href="#planes" class="rounded-xl bg-blue-600 px-6 py-3.5 text-center font-black text-white shadow-xl shadow-blue-950 hover:bg-blue-500">Ver planes y precios</a>
                        <a href="#servicios" class="rounded-xl border border-white/20 bg-white/5 px-6 py-3.5 text-center font-black text-white hover:bg-white/10">Explorar servicios</a>
                        <a href="{{ $manualUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 rounded-xl border border-emerald-300/40 bg-emerald-400/15 px-6 py-3.5 text-center font-black text-emerald-100 transition hover:-translate-y-0.5 hover:bg-emerald-400/25" aria-label="Abrir el manual de usuario en PDF">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3h9l3 3v15H6V3Zm9 0v4h4M9 12h6m-6 4h4"/></svg>
                            Manual de usuario
                        </a>
                    </div>
                    <div class="mt-9 flex flex-wrap gap-x-7 gap-y-3 text-sm font-semibold text-slate-300">
                        <span>✓ Implementación guiada</span><span>✓ Roles configurables</span><span>✓ Licencias controladas</span>
                    </div>
                </div>

                <div class="rounded-[28px] border border-white/15 bg-white/10 p-3 shadow-2xl shadow-blue-950/60 backdrop-blur">
                    <div class="overflow-hidden rounded-2xl bg-slate-50 text-slate-900">
                        <div class="flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4">
                            <div><p class="text-xs font-black uppercase tracking-widest text-blue-600">Operación actual</p><p class="font-black">Resumen de la estación</p></div>
                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-black text-emerald-700">En línea</span>
                        </div>
                        <div class="grid gap-3 p-5 sm:grid-cols-3">
                            <div class="rounded-2xl border border-slate-200 bg-white p-4"><span class="text-xs font-bold text-slate-400">Ventas de hoy</span><b class="mt-2 block text-xl">RD$ 185,420</b><small class="text-emerald-600">+12.4%</small></div>
                            <div class="rounded-2xl border border-slate-200 bg-white p-4"><span class="text-xs font-bold text-slate-400">Inventario</span><b class="mt-2 block text-xl">6,840 gal</b><small class="text-blue-600">Nivel seguro</small></div>
                            <div class="rounded-2xl border border-slate-200 bg-white p-4"><span class="text-xs font-bold text-slate-400">Caja</span><b class="mt-2 block text-xl">Cuadrada</b><small class="text-emerald-600">Sin diferencias</small></div>
                        </div>
                        <div class="px-5 pb-5">
                            <div class="rounded-2xl bg-slate-950 p-5 text-white">
                                <div class="flex justify-between text-sm"><b>Tanque principal</b><span class="text-emerald-300">68%</span></div>
                                <div class="mt-3 h-3 overflow-hidden rounded-full bg-white/10"><div class="h-full w-[68%] rounded-full bg-gradient-to-r from-blue-500 to-emerald-400"></div></div>
                                <div class="mt-4 grid grid-cols-4 gap-2 text-center text-xs">@foreach (['D-01', 'D-02', 'D-03', 'D-04'] as $dispenser)<span class="rounded-lg bg-white/10 px-2 py-2">{{ $dispenser }}<b class="mt-1 block text-emerald-300">Activo</b></span>@endforeach</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="border-b border-slate-200/80 bg-gradient-to-r from-slate-100 via-blue-50 to-emerald-50/70">
            <div class="mx-auto grid max-w-7xl grid-cols-1 gap-6 px-5 py-8 text-center sm:grid-cols-3 lg:px-8">
                @foreach ([['46', 'Permisos configurables'], ['9+', 'Áreas operativas'], ['100%', 'Trazabilidad']] as [$value, $label])
                    <div><b class="text-2xl font-black text-slate-950">{{ $value }}</b><p class="mt-1 text-xs font-bold uppercase tracking-wider text-slate-400">{{ $label }}</p></div>
                @endforeach
            </div>
        </section>

        <section id="servicios" class="mx-auto max-w-7xl scroll-mt-20 px-5 py-20 lg:px-8 lg:py-28">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">Todo el servicio en una plataforma</p>
                <h2 class="mt-3 text-4xl font-black tracking-tight text-slate-950">Herramientas para operar con orden y crecer con control</h2>
                <p class="mt-4 leading-7 text-slate-500">Cada módulo se conecta con los demás para evitar duplicidad, reducir errores y conservar un historial verificable.</p>
            </div>
            <div class="mt-12 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($services as $service)
                    <article class="group rounded-2xl border border-slate-200/80 bg-gradient-to-br from-slate-50 to-blue-50/70 p-6 shadow-sm transition hover:-translate-y-1 hover:border-blue-200 hover:shadow-xl">
                        <div class="grid h-12 w-12 place-items-center rounded-2xl bg-blue-50 text-xl font-black text-blue-700 group-hover:bg-blue-600 group-hover:text-white">{{ $service['icon'] }}</div>
                        <h3 class="mt-5 text-lg font-black text-slate-950">{{ $service['name'] }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-500">{{ $service['description'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <section id="beneficios" class="scroll-mt-20 bg-slate-950 py-20 text-white lg:py-28">
            <div class="mx-auto grid max-w-7xl gap-10 px-5 lg:grid-cols-2 lg:px-8">
                <div class="rounded-3xl border border-emerald-400/20 bg-emerald-400/10 p-7 sm:p-9">
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-emerald-300">Ventajas principales</p>
                    <h2 class="mt-3 text-3xl font-black">Lo que mejora en su operación</h2>
                    <ul class="mt-7 space-y-4">
                        @foreach ($advantages as $advantage)
                            <li class="flex gap-3 text-sm leading-6 text-slate-200"><span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-emerald-400 font-black text-slate-950">✓</span><span>{{ $advantage }}</span></li>
                        @endforeach
                    </ul>
                </div>
                <div class="rounded-3xl border border-amber-300/20 bg-amber-300/10 p-7 sm:p-9">
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-amber-300">Transparencia antes de contratar</p>
                    <h2 class="mt-3 text-3xl font-black">Consideraciones y límites</h2>
                    <p class="mt-3 text-sm leading-6 text-slate-300">Ningún sistema funciona solo. Estos son los puntos que deben planificarse para obtener buenos resultados.</p>
                    <ul class="mt-7 space-y-4">
                        @foreach ($considerations as $consideration)
                            <li class="flex gap-3 text-sm leading-6 text-slate-200"><span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-amber-300 font-black text-slate-950">!</span><span>{{ $consideration }}</span></li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>

        <section id="planes" class="scroll-mt-20 bg-gradient-to-br from-slate-100 via-blue-50/70 to-emerald-50/60 py-20 lg:py-28">
            <div class="mx-auto max-w-7xl px-5 lg:px-8">
                <div class="mx-auto max-w-3xl text-center">
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">Planes en pesos dominicanos</p>
                    <h2 class="mt-3 text-4xl font-black tracking-tight text-slate-950">Una licencia para cada etapa del negocio</h2>
                    <p class="mt-4 text-slate-500">Precios mensuales sugeridos. La cantidad definitiva de usuarios y la duración se establecen al activar cada licencia.</p>
                </div>

                <div class="mt-12 grid gap-6 lg:grid-cols-3 lg:items-stretch">
                    @foreach ($plans as $plan)
                        <article class="relative flex flex-col rounded-3xl border p-7 {{ $plan['featured'] ? 'border-blue-600 bg-slate-950 text-white shadow-2xl shadow-blue-200' : 'border-slate-200 bg-gradient-to-br from-slate-50 to-blue-50/70 text-slate-900 shadow-sm' }}">
                            @if ($plan['featured'])<span class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-blue-600 px-4 py-1.5 text-[10px] font-black uppercase tracking-widest text-white">Más recomendado</span>@endif
                            <p class="text-sm font-black uppercase tracking-widest {{ $plan['featured'] ? 'text-blue-300' : 'text-blue-600' }}">{{ $plan['name'] }}</p>
                            <div class="mt-4 flex items-end gap-2"><span class="text-lg font-bold">RD$</span><b class="text-5xl font-black tracking-tight">{{ number_format($plan['price']) }}</b><span class="pb-1 text-sm {{ $plan['featured'] ? 'text-slate-400' : 'text-slate-500' }}">/ {{ $plan['period'] }}</span></div>
                            <p class="mt-4 min-h-12 text-sm leading-6 {{ $plan['featured'] ? 'text-slate-300' : 'text-slate-500' }}">{{ $plan['description'] }}</p>
                            <div class="mt-5 grid grid-cols-2 gap-3 text-center text-xs font-bold">
                                <span class="rounded-xl {{ $plan['featured'] ? 'bg-white/10' : 'bg-slate-100' }} px-3 py-3">Hasta {{ $plan['users'] }} usuarios</span>
                                <span class="rounded-xl {{ $plan['featured'] ? 'bg-white/10' : 'bg-slate-100' }} px-3 py-3">{{ $plan['stations'] }}</span>
                            </div>
                            <ul class="mt-6 flex-1 space-y-3 text-sm">
                                @foreach ($plan['features'] as $feature)<li class="flex gap-2"><span class="font-black text-emerald-500">✓</span><span>{{ $feature }}</span></li>@endforeach
                            </ul>
                            <a href="{{ isset($plan['code']) ? route('checkout.create', $plan['code']) : route('login') }}" class="mt-7 rounded-xl px-5 py-3 text-center text-sm font-black {{ $plan['featured'] ? 'bg-blue-600 text-white hover:bg-blue-500' : 'bg-slate-950 text-white hover:bg-blue-700' }}">Contratar este plan</a>
                        </article>
                    @endforeach
                </div>
                <p class="mt-6 text-center text-xs font-bold leading-5 text-slate-950">Precios expresados en pesos dominicanos. Implementaciones especiales, migraciones, equipos e integraciones externas pueden cotizarse por separado. Impuestos no incluidos.</p>
            </div>
        </section>

        <section id="preguntas" class="mx-auto max-w-4xl scroll-mt-20 px-5 py-20 lg:py-28">
            <div class="text-center"><p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">Preguntas frecuentes</p><h2 class="mt-3 text-4xl font-black tracking-tight">Antes de comenzar</h2></div>
            <div class="mt-10 space-y-4">
                @foreach ([
                    ['¿Puedo limitar lo que ve cada usuario?', 'Sí. Los permisos se configuran por módulo y acción para cada rol. Si un permiso no está asignado, el usuario no ve ni puede abrir esa función.'],
                    ['¿Qué ocurre cuando vence una licencia?', 'El acceso de la empresa queda bloqueado de forma segura hasta que la licencia sea renovada o reactivada.'],
                    ['¿Los usuarios comparten contraseña?', 'El sistema permite credenciales independientes, recuperación de contraseña y cambio obligatorio. Para producción se recomienda una contraseña distinta por persona.'],
                    ['¿Puedo administrar varias empresas?', 'Sí. La plataforma permite administrar empresas, licencias, usuarios, roles y auditoría desde un panel centralizado.'],
                ] as [$question, $answer])
                    <details class="rounded-2xl border border-slate-200/80 bg-gradient-to-r from-slate-50 to-blue-50/60 p-5 shadow-sm"><summary class="cursor-pointer list-none font-black text-slate-950">{{ $question }}</summary><p class="mt-3 text-sm leading-6 text-slate-500">{{ $answer }}</p></details>
                @endforeach
            </div>
        </section>

        <section class="mx-5 mb-10 rounded-3xl bg-gradient-to-r from-blue-700 to-emerald-600 px-6 py-12 text-center text-white lg:mx-auto lg:max-w-7xl">
            <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-100">GLP Control</p>
            <h2 class="mx-auto mt-3 max-w-3xl text-3xl font-black tracking-tight sm:text-4xl">Convierta la operación diaria en información para crecer.</h2>
            <p class="mx-auto mt-4 max-w-2xl text-sm leading-6 text-blue-50">Seleccione el plan que se ajuste a su empresa, pague por transferencia y active su licencia después de la verificación.</p>
            <a href="#planes" class="mt-7 inline-block rounded-xl bg-white px-6 py-3 font-black text-blue-700 shadow-xl">Seleccionar un plan</a>
        </section>
    </main>

    <footer class="relative overflow-hidden bg-slate-950 text-white">
        <div class="absolute -bottom-32 -right-24 h-80 w-80 rounded-full bg-emerald-500/10 blur-3xl"></div>
        <div class="absolute -left-32 top-0 h-72 w-72 rounded-full bg-blue-600/10 blur-3xl"></div>
        <div class="relative mx-auto max-w-7xl px-5 py-14 lg:px-8">
            <div class="grid gap-10 border-b border-white/10 pb-10 md:grid-cols-[1.3fr_.7fr]">
                <div class="max-w-md">
                    <p class="text-2xl font-black tracking-tight">GLP <span class="text-emerald-400">CONTROL</span></p>
                    <p class="mt-4 text-sm leading-7 text-slate-400">Plataforma de gestión integral para estaciones de GLP: operaciones, inventario, facturación, seguridad y crecimiento empresarial en un solo lugar.</p>
                </div>

                <div>
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-300">Atención comercial</p>
                    <p class="mt-4 text-sm leading-6 text-slate-400">Orientación sobre planes, implementación, configuración de empresas, licencias y acompañamiento operativo.</p>
                    <a href="https://wa.me/18299437780" target="_blank" rel="noopener noreferrer" class="mt-4 inline-block text-sm font-black text-emerald-400 hover:text-emerald-300">Contactar por WhatsApp →</a>
                </div>
            </div>

            <div class="flex flex-col justify-between gap-3 pt-7 text-xs text-slate-500 sm:flex-row">
                <span>© {{ now()->year }} GLP Control. Todos los derechos reservados.</span>
                <nav class="flex flex-wrap gap-x-4 gap-y-2" aria-label="Información legal">
                    <a class="hover:text-white" href="{{ route('legal.security') }}">Seguridad</a>
                    <a class="hover:text-white" href="{{ route('legal.privacy') }}">Privacidad</a>
                    <a class="hover:text-white" href="{{ route('legal.terms') }}">Términos y descargos</a>
                </nav>
            </div>
        </div>
    </footer>
</body>
</html>
