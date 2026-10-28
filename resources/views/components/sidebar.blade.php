<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-[min(20rem,88vw)] max-w-full -translate-x-full flex-col bg-slate-950 text-slate-300 shadow-2xl shadow-slate-950/40 transition-transform duration-300 ease-out will-change-transform xl:static xl:w-72 xl:translate-x-0 xl:shadow-none">
    <div class="flex h-20 items-center justify-between border-b border-white/10 px-5 sm:px-6">
        <div class="flex items-center gap-2">
            <a href="{{ route('dashboard') }}" class="text-xl font-black tracking-tight text-white">GLP <span class="text-emerald-400">CONTROL</span></a>
            <button type="button" class="open-system-updates-btn rounded-md bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-black text-emerald-400 border border-emerald-500/20 tracking-wider hover:bg-emerald-500/20 transition cursor-pointer" title="Ver Novedades del Sistema">v{{ config('app.version') }}</button>
        </div>
        <button id="close-sidebar" type="button" class="grid h-11 w-11 place-items-center rounded-xl text-slate-400 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 xl:hidden" aria-label="Cerrar menú" aria-controls="sidebar">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>
    <nav class="flex-1 touch-pan-y overflow-y-auto px-3 py-5 sm:px-4" aria-label="Navegación principal">
        @foreach(config('navigation.groups') as $group => $items)
            @php($visibleItems = collect($items)->filter(fn($item) => auth()->user()->can($item['permission']) && Route::has($item['route'])))
            @if($visibleItems->isNotEmpty())
                <p class="mb-2 {{ $loop->first ? '' : 'mt-7' }} px-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ $group }}</p>
                @foreach($visibleItems as $item)
                    <a class="nav-link {{ request()->routeIs(...$item['active']) ? 'nav-active' : '' }}" href="{{ route($item['route']) }}"><x-icon :name="$item['icon']" class="nav-icon h-5 w-5"/><span>{{ $item['label'] }}</span></a>
                @endforeach
            @endif
        @endforeach
    </nav>
    <div class="border-t border-white/10 p-4">
        <p class="text-xs font-semibold text-white">{{ auth()->user()->station?->name ?? 'Sin estación' }}</p>
        <button type="button" class="open-system-updates-btn mt-0.5 block text-left text-[11px] text-slate-400 hover:text-emerald-400 transition cursor-pointer" title="Ver Novedades del Sistema">GLP Control v{{ config('app.version') }} · Novedades &rarr;</button>
    </div>
</aside>
