<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Master · GLP Control')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="master-layout bg-slate-100 text-slate-900 antialiased">
    @php($masterLinks = [
        ['master.dashboard', 'Panel general'],
        ['master.ecf-engine.index', 'Motor e-CF / DGII'],
        ['master.companies.index', 'Empresas'],
        ['master.licenses.index', 'Licencias'],
        ['master.plans.index', 'Planes comerciales'],
        ['master.payments.index', 'Pagos y órdenes'],
        ['master.users.index', 'Usuarios'],
        ['master.roles.index', 'Roles y permisos'],
        ['master.audit.index', 'Auditoría global'],
    ])
    <div class="min-h-screen lg:flex">
        <div class="bg-slate-950 text-slate-300 lg:hidden">
            <div class="flex items-center justify-between gap-4 px-5 py-4">
                <div>
                    <p class="text-lg font-black text-white flex items-center gap-1.5"><span>GLP <span class="text-emerald-400">CONTROL</span></span> <span class="rounded-md bg-amber-400/10 px-1.5 py-0.5 text-[10px] font-bold text-amber-400 border border-amber-400/20">v{{ config('app.version') }}</span></p>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-amber-400">Administración Master</p>
                </div>
                <details class="group relative">
                    <summary class="cursor-pointer list-none rounded-xl bg-white/10 px-4 py-2 text-sm font-black text-white">
                        Menú <span class="ml-1 inline-block transition group-open:rotate-180">⌄</span>
                    </summary>
                    <div class="absolute right-0 z-50 mt-3 w-72 max-w-[calc(100vw-2.5rem)] max-h-[calc(100vh-5rem)] overflow-y-auto rounded-2xl border border-white/10 bg-slate-950 p-3 shadow-2xl">
                        <nav class="space-y-1">
                            @foreach ($masterLinks as [$route, $label])
                                <a href="{{ route($route) }}" class="block rounded-xl px-4 py-3 text-sm font-bold {{ request()->routeIs($route) || request()->routeIs(str_replace('.index', '.*', $route)) ? 'bg-blue-600 text-white' : 'hover:bg-white/10' }}">{{ $label }}</a>
                            @endforeach
                        </nav>
                        <div class="mt-3 border-t border-white/10 p-3">
                            <p class="text-sm font-bold text-white">{{ auth()->user()->name }}</p>
                            <p class="text-xs text-slate-500">Cuenta Master</p>
                            <form method="post" action="{{ route('logout') }}" class="mt-3">
                                @csrf
                                <button class="w-full rounded-xl bg-white/10 px-4 py-2 text-left text-sm font-bold text-red-300">Cerrar sesión</button>
                            </form>
                        </div>
                    </div>
                </details>
            </div>
        </div>

        <aside class="hidden bg-slate-950 text-slate-300 lg:sticky lg:top-0 lg:flex lg:h-screen lg:w-72 lg:flex-col lg:overflow-y-auto scrollbar-thin">
            <div class="border-b border-white/10 px-6 py-6 flex-none">
                <div class="flex items-center gap-2">
                    <a href="{{ route('master.dashboard') }}" class="text-xl font-black text-white">GLP <span class="text-emerald-400">CONTROL</span></a>
                    <span class="rounded-md bg-amber-400/10 px-1.5 py-0.5 text-[10px] font-bold text-amber-400 border border-amber-400/20">v{{ config('app.version') }}</span>
                </div>
                <p class="mt-1 text-xs font-bold uppercase tracking-widest text-amber-400">Administración Master</p>
            </div>

            <nav class="flex-1 touch-pan-y space-y-1 p-4 overflow-y-auto scrollbar-thin">
                @foreach ($masterLinks as [$route, $label])
                    <a
                        href="{{ route($route) }}"
                        class="block rounded-xl px-4 py-3 text-sm font-bold transition {{ request()->routeIs($route) || request()->routeIs(str_replace('.index', '.*', $route)) ? 'bg-blue-600 text-white shadow-sm' : 'hover:bg-white/10 text-slate-300' }}"
                    >
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="border-t border-white/10 p-4 flex-none bg-slate-950">
                <div class="rounded-xl bg-white/5 p-3">
                    <p class="text-sm font-bold text-white">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-slate-400">Cuenta Master Global</p>
                </div>
                <form method="post" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button class="w-full rounded-xl bg-white/10 px-4 py-2 text-left text-sm font-bold text-red-300 transition hover:bg-white/15">
                        Cerrar sesión
                    </button>
                </form>
            </div>
        </aside>

        <div class="min-w-0 flex-1 flex flex-col min-h-screen">
            <header class="sticky top-0 z-20 border-b border-slate-200 bg-white px-3 py-3 shadow-xs sm:px-8 sm:py-4">
                <div class="mx-auto flex w-full max-w-[1600px] flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    <div class="min-w-0 flex-1">
                        <p class="text-[10px] font-bold uppercase tracking-widest text-blue-600 sm:text-xs">Control global SaaS</p>
                        <h1 class="text-lg font-black leading-tight text-slate-900 sm:text-xl">@yield('heading', 'Administración Master')</h1>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <a href="{{ route('home') }}" target="_blank" class="hidden sm:inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition">
                            <span>Ver sitio público</span>
                            <span class="text-slate-400">↗</span>
                        </a>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-extrabold text-amber-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            MASTER
                        </span>
                    </div>
                </div>
            </header>

            <main class="mx-auto max-w-[1600px] w-full p-5 sm:p-8">
                @if (session('status'))
                    <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                        <b>No se pudo completar:</b> {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
    @include('components.pwa-install')
    @include('components.system-updates-modal')
</body>
</html>
