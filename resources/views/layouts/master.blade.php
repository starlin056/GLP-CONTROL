<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Master · GLP Control')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-layout bg-slate-100 text-slate-900 antialiased">
    @php($masterLinks = [
        ['master.dashboard', 'Panel general'],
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
                    <p class="text-lg font-black text-white">GLP <span class="text-emerald-400">CONTROL</span></p>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-amber-400">Administración Master</p>
                </div>
                <details class="group relative">
                    <summary class="cursor-pointer list-none rounded-xl bg-white/10 px-4 py-2 text-sm font-black text-white">
                        Menú <span class="ml-1 inline-block transition group-open:rotate-180">⌄</span>
                    </summary>
                    <div class="absolute right-0 z-50 mt-3 w-72 max-w-[calc(100vw-2.5rem)] overflow-hidden rounded-2xl border border-white/10 bg-slate-950 p-3 shadow-2xl">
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

        <aside class="hidden bg-slate-950 text-slate-300 lg:flex lg:w-72 lg:flex-col">
            <div class="border-b border-white/10 px-6 py-6">
                <p class="text-xl font-black text-white">GLP <span class="text-emerald-400">CONTROL</span></p>
                <p class="mt-1 text-xs font-bold uppercase tracking-widest text-amber-400">Administración Master</p>
            </div>

            <nav class="flex-1 space-y-1 p-4">
                @foreach ($masterLinks as [$route, $label])
                    <a
                        href="{{ route($route) }}"
                        class="block rounded-xl px-4 py-3 text-sm font-bold {{ request()->routeIs($route) || request()->routeIs(str_replace('.index', '.*', $route)) ? 'bg-blue-600 text-white' : 'hover:bg-white/10' }}"
                    >
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="border-t border-white/10 p-4">
                <p class="text-sm font-bold text-white">{{ auth()->user()->name }}</p>
                <p class="text-xs text-slate-500">Cuenta Master</p>
                <form method="post" action="{{ route('logout') }}" class="mt-4">
                    @csrf
                    <button class="w-full rounded-xl bg-white/10 px-4 py-2 text-left text-sm font-bold text-red-300 hover:bg-white/15">
                        Cerrar sesión
                    </button>
                </form>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="border-b border-slate-200 bg-white px-5 py-5 sm:px-8">
                <div class="mx-auto flex max-w-7xl items-center justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Control global</p>
                        <h1 class="text-xl font-black">@yield('heading', 'Administración Master')</h1>
                    </div>
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">MASTER</span>
                </div>
            </header>

            <main class="mx-auto max-w-7xl p-5 sm:p-8">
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
</body>
</html>
