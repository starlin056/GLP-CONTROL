<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Master · GLP Control')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="master-layout bg-slate-100 text-slate-900 antialiased">
    <div class="min-h-screen xl:flex" data-app-frame>
        <aside
            id="sidebar"
            aria-label="Menú de administración Master"
            class="fixed inset-y-0 left-0 z-40 flex h-dvh w-[min(20rem,88vw)] max-w-full -translate-x-full flex-col bg-slate-950 text-slate-300 shadow-2xl shadow-slate-950/40 transition-transform duration-300 ease-out will-change-transform xl:static xl:h-dvh xl:w-72 xl:translate-x-0 xl:shadow-none"
        >
            <div class="flex shrink-0 items-center justify-between border-b border-white/10 px-5 py-5 sm:px-6">
                <div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('master.dashboard') }}" class="rounded-lg text-xl font-black text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400">GLP <span class="text-emerald-400">CONTROL</span></a>
                        <span class="rounded-md border border-amber-400/20 bg-amber-400/10 px-1.5 py-0.5 text-[10px] font-bold text-amber-400">v{{ config('app.version') }}</span>
                    </div>
                    <p class="mt-1 text-[10px] font-bold uppercase tracking-widest text-amber-400">Administración Master</p>
                </div>
                <button id="close-sidebar" type="button" class="grid h-11 w-11 place-items-center rounded-xl text-slate-300 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 xl:hidden" aria-label="Cerrar menú Master" aria-controls="sidebar">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <nav class="min-h-0 flex-1 touch-pan-y overflow-y-auto overscroll-contain px-3 py-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] sm:px-4" aria-label="Navegación Master">
                @foreach(config('navigation.master_groups', []) as $group => $items)
                    <div class="{{ $loop->first ? '' : 'mt-6' }}" role="group" aria-label="{{ $group }}">
                        <p class="mb-2 px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $group }}</p>
                        <div class="space-y-1">
                            @foreach($items as $item)
                                @php($isActive = request()->routeIs(...$item['active']))
                                <a
                                    href="{{ route($item['route']) }}"
                                    class="nav-link {{ $isActive ? 'nav-active' : '' }}"
                                    @if($isActive) aria-current="page" @endif
                                >
                                    <x-icon :name="$item['icon']" class="nav-icon h-5 w-5" />
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="shrink-0 border-t border-white/10 bg-slate-950 p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                <div class="rounded-xl bg-white/5 p-3">
                    <p class="truncate text-sm font-bold text-white">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-slate-400">Cuenta Master Global</p>
                </div>
                <form method="post" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button class="w-full rounded-xl bg-white/10 px-4 py-2.5 text-left text-sm font-bold text-red-300 transition hover:bg-white/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400">
                        Cerrar sesión
                    </button>
                </form>
            </div>
        </aside>

        <div class="min-w-0 flex-1 flex flex-col min-h-screen" data-app-shell data-app-scroll>
            <header class="sticky top-0 z-20 border-b border-slate-200 bg-white px-3 py-3 shadow-xs sm:px-8 sm:py-4">
                <div class="mx-auto flex w-full max-w-[1600px] flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                        <button id="open-sidebar" type="button" class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-slate-600 transition hover:bg-slate-100 hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 xl:hidden" aria-label="Abrir menú Master" aria-controls="sidebar" aria-expanded="false">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
                        </button>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-blue-600 sm:text-xs">Control global SaaS</p>
                            <h1 class="truncate text-lg font-black leading-tight text-slate-900 sm:text-xl">@yield('heading', 'Administración Master')</h1>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="hidden sm:inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition">
                            <span>Ver sitio público</span>
                            <span class="text-slate-400" aria-hidden="true">↗</span>
                        </a>
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-extrabold text-amber-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500" aria-hidden="true"></span>
                            MASTER
                        </span>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1600px] p-4 sm:p-8">
                @if (session('status'))
                    <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                        <b>No se pudo completar:</b> {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
    <div id="sidebar-overlay" class="fixed inset-0 z-30 bg-slate-950/60 opacity-0 pointer-events-none transition-opacity duration-300 ease-out backdrop-blur-[2px] xl:hidden" aria-hidden="true"></div>
    @include('components.pwa-install')
    @include('components.system-updates-modal')
</body>
</html>
