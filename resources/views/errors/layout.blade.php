<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('code') · @yield('title') · GLP Control</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 font-sans text-slate-900 antialiased">
    <main class="relative grid min-h-screen place-items-center overflow-hidden px-5 py-10">
        <div class="absolute -left-24 top-1/4 h-72 w-72 rounded-full bg-blue-600/20 blur-3xl"></div>
        <div class="absolute -right-24 bottom-1/4 h-72 w-72 rounded-full bg-emerald-500/15 blur-3xl"></div>

        <section class="relative w-full max-w-2xl overflow-hidden rounded-3xl border border-white/10 bg-white shadow-2xl shadow-black/40">
            <div class="h-2 bg-gradient-to-r from-blue-600 via-cyan-500 to-emerald-500"></div>
            <div class="p-7 sm:p-10">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-xl font-black tracking-tight text-slate-950">GLP <span class="text-emerald-500">CONTROL</span></p>
                        <p class="mt-1 text-[10px] font-black uppercase tracking-[0.25em] text-slate-400">Protección del sistema</p>
                    </div>
                    <span class="rounded-2xl bg-slate-950 px-4 py-2 font-mono text-2xl font-black text-white">@yield('code')</span>
                </div>

                <div class="my-8 border-t border-slate-100"></div>

                <div class="flex flex-col gap-6 sm:flex-row sm:items-start">
                    <div class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-blue-50 text-3xl text-blue-700" aria-hidden="true">!</div>
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">No se pudo completar la solicitud</p>
                        <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">@yield('title')</h1>
                        <p class="mt-3 text-base leading-7 text-slate-600">@yield('message')</p>
                        @hasSection('detail')
                            <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-950">@yield('detail')</div>
                        @endif
                    </div>
                </div>

                <div class="mt-8 flex flex-col gap-3 border-t border-slate-100 pt-6 sm:flex-row">
                    @auth
                        <a href="{{ route(auth()->user()->is_master ? 'master.dashboard' : 'dashboard') }}" class="rounded-xl bg-blue-600 px-5 py-3 text-center text-sm font-black text-white hover:bg-blue-700">Volver a mi panel</a>
                        <form method="post" action="{{ route('logout') }}">
                            @csrf
                            <button class="w-full rounded-xl border border-slate-300 px-5 py-3 text-sm font-black text-slate-700 hover:bg-slate-50">Cerrar sesión y cambiar de usuario</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="rounded-xl bg-blue-600 px-5 py-3 text-center text-sm font-black text-white hover:bg-blue-700">Ir al inicio de sesión</a>
                    @endauth
                    <button type="button" data-history-back class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-black text-slate-600 hover:bg-slate-50">Regresar</button>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
