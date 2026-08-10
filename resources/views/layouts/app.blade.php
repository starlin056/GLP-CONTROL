<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'GLP Control')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-layout bg-slate-50 text-slate-900 antialiased">
    <div class="min-h-screen xl:flex">
        @include('components.sidebar')
        <div class="min-w-0 flex-1">
            <x-navbar />
            <main class="mx-auto max-w-[1500px] p-4 sm:p-8">@yield('content')</main>
        </div>
    </div>
    <div id="sidebar-overlay" class="fixed inset-0 z-30 bg-slate-950/60 opacity-0 pointer-events-none transition-opacity duration-300 ease-out backdrop-blur-[2px] xl:hidden" aria-hidden="true"></div>
    <div id="system-updates-modal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm" style="display:none;position:fixed;inset:0;z-index:9999;align-items:center;justify-content:center;background:rgba(2,6,23,.68);padding:1rem;" role="dialog" aria-modal="true" aria-labelledby="system-updates-title">
        <div class="w-full max-w-xl overflow-hidden rounded-3xl bg-white shadow-2xl">
            <div class="bg-gradient-to-r from-blue-700 to-indigo-700 p-6 text-white"><p class="text-xs font-bold uppercase tracking-[.18em] text-blue-100">Actualización del sistema</p><h2 id="system-updates-title" class="mt-2 text-2xl font-black">Novedades de GLP Control</h2><p id="system-updates-version" class="mt-1 text-xs font-semibold text-blue-100"></p></div>
            <div class="max-h-[65vh] overflow-y-auto p-6"><div id="system-updates-items" class="space-y-4"></div><div id="system-updates-notice" class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900"></div></div>
            <div class="flex justify-end border-t border-slate-100 p-4"><button id="system-updates-close" type="button" class="rounded-xl bg-slate-900 px-5 py-3 text-sm font-bold text-white transition hover:bg-slate-700">Continuar</button></div>
        </div>
    </div>
    <script nonce="{{ $cspNonce ?? '' }}">
        (() => {
            const modal = document.getElementById('system-updates-modal');
            const close = document.getElementById('system-updates-close');
            if (!modal || !close) return;
            const storageKey = 'glp-control-system-updates-version';
            const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (character) => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', "'":'&#039;', '"':'&quot;' }[character]));
            const hide = () => { modal.classList.add('hidden'); modal.classList.remove('flex'); modal.style.display = 'none'; };
            close.addEventListener('click', hide);
            fetch('{{ route('system-updates') }}', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((response) => response.ok ? response.json() : null)
                .then((updates) => {
                    if (!updates || localStorage.getItem(storageKey) === updates.version) return;
                    document.getElementById('system-updates-version').textContent = `Versión ${escapeHtml(updates.version)}`;
                    document.getElementById('system-updates-items').innerHTML = (updates.items || []).map((item) => `<article class="rounded-2xl border border-slate-200 bg-slate-50 p-4"><h3 class="font-black text-slate-900">${escapeHtml(item.title)}</h3><p class="mt-1 text-sm leading-6 text-slate-600">${escapeHtml(item.message)}</p></article>`).join('');
                    document.getElementById('system-updates-notice').textContent = updates.notice || '';
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    modal.style.display = 'flex';
                    close.addEventListener('click', () => localStorage.setItem(storageKey, updates.version), { once: true });
                })
                .catch(() => {});
        })();
    </script>
</body>
</html>
