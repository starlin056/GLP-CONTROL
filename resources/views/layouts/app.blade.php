<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'GLP Control')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-layout bg-slate-50 text-slate-900 antialiased">
    <div class="min-h-screen xl:flex" data-app-frame>
        @include('components.sidebar')
        <div class="min-w-0 flex-1" data-app-shell data-app-scroll>
            <x-navbar />
            @if(isset($licenseHealth) && ($licenseHealth['should_notify_renewal'] ?? false))
                <div class="border-b border-rose-200 bg-gradient-to-r from-rose-50 via-amber-50 to-rose-50 px-4 py-3 sm:px-8 shadow-xs" role="alert">
                    <div class="mx-auto flex max-w-[1500px] flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-2.5 text-rose-900 text-xs sm:text-sm font-semibold">
                            <span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-rose-600 text-white font-black text-xs animate-pulse">!</span>
                            <span>
                                <strong class="font-bold">Aviso de Licencia:</strong>
                                {{ $licenseHealth['renewal_warning_message'] ?? 'Su licencia vencerá pronto.' }}
                            </span>
                        </div>
                        <a href="{{ route('license.pay') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2 text-xs font-black text-white shadow-xs hover:bg-rose-700 transition flex-none">
                            <span>Pagar Licencia Ahora</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                </div>
            @endif
            <main class="mx-auto max-w-[1500px] p-4 sm:p-8">@yield('content')</main>
        </div>
    </div>
    <div id="sidebar-overlay" class="fixed inset-0 z-30 bg-slate-950/60 opacity-0 pointer-events-none transition-opacity duration-300 ease-out backdrop-blur-[2px] xl:hidden" aria-hidden="true"></div>
    @include('components.pwa-install')
    @include('components.system-updates-modal')
</body>
</html>
