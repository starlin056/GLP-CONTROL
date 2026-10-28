<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Renovación de Licencia · GLP Control')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <header class="border-b border-white/10 bg-slate-950 text-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-4">
            <div class="flex items-center gap-2">
                <a href="{{ route('home') }}" class="text-xl font-black">GLP <span class="text-emerald-400">CONTROL</span></a>
                <span class="rounded-md bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-black text-emerald-400 border border-emerald-500/20 tracking-wider">v{{ config('app.version') }}</span>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('login') }}" class="rounded-xl bg-white px-4 py-2.5 text-xs font-black text-slate-950 transition hover:bg-slate-200">Ir al inicio de sesión</a>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl p-4 sm:p-8">
        @yield('content')
    </main>

    <footer class="mt-12 border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500">
        <div class="mx-auto max-w-6xl px-4 flex flex-col sm:flex-row items-center justify-between gap-2">
            <span>© {{ now()->year }} GLP Control · Sistema de Gestión Operativa para Estaciones</span>
            <span>Soporte: <strong>829-943-7780</strong> · starlin056@gmail.com</span>
        </div>
    </footer>
    @include('components.pwa-install')
</body>
</html>
