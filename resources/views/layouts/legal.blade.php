<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description')">
    <title>@yield('title') · GLP Control</title>
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <header class="border-b border-white/10 bg-slate-950 text-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-4">
            <a href="{{ route('home') }}" class="text-xl font-black">GLP <span class="text-emerald-400">CONTROL</span></a>
            <a href="{{ route('login') }}" class="rounded-xl bg-white px-4 py-2.5 text-sm font-black text-slate-950">Iniciar sesión</a>
        </div>
    </header>

    <main class="mx-auto grid max-w-6xl gap-7 px-5 py-10 lg:grid-cols-[260px_1fr] lg:py-14">
        <aside class="h-fit rounded-2xl bg-slate-950 p-5 text-white lg:sticky lg:top-5">
            <p class="text-xs font-black uppercase tracking-[0.18em] text-blue-300">Documentos legales</p>
            <nav class="mt-4 grid gap-2 text-sm font-bold" aria-label="Documentos legales">
                <a href="{{ route('legal.security') }}" class="rounded-xl px-3 py-2.5 hover:bg-white/10">Política de seguridad</a>
                <a href="{{ route('legal.privacy') }}" class="rounded-xl px-3 py-2.5 hover:bg-white/10">Política de privacidad</a>
                <a href="{{ route('legal.terms') }}" class="rounded-xl px-3 py-2.5 hover:bg-white/10">Términos y descargos</a>
            </nav>
            <div class="mt-5 border-t border-white/10 pt-4 text-xs leading-5 text-slate-400">
                <p>Versión {{ config('legal.version') }}</p>
                <p>Vigente desde {{ \Illuminate\Support\Carbon::parse(config('legal.effective_date'))->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</p>
            </div>
        </aside>

        <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">
            <p class="text-xs font-black uppercase tracking-[0.2em] text-blue-600">GLP Control · Documento oficial</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight sm:text-4xl">@yield('heading')</h1>
            <p class="mt-4 border-b border-slate-200 pb-6 text-sm leading-6 text-slate-500">@yield('lead')</p>
            <div class="legal-content mt-8 space-y-8 text-sm leading-7 text-slate-700">
                @yield('content')
            </div>
        </article>
    </main>

    <footer class="bg-slate-950 text-white">
        <div class="mx-auto flex max-w-6xl flex-col justify-between gap-4 px-5 py-8 text-xs text-slate-400 sm:flex-row">
            <span>© {{ now()->year }} GLP Control. Todos los derechos reservados.</span>
            <span>Contacto: <a class="font-bold text-emerald-400" href="mailto:{{ config('legal.contact_email') }}">{{ config('legal.contact_email') }}</a></span>
        </div>
    </footer>
    @include('components.pwa-install')
</body>
</html>
