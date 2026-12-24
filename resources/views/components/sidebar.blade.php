<aside
    id="sidebar"
    aria-label="Menú principal"
    class="fixed inset-y-0 left-0 z-40 flex h-dvh w-[min(20rem,88vw)] max-w-full -translate-x-full flex-col border-r border-slate-800/80 bg-slate-950 text-slate-300 shadow-2xl shadow-slate-950/40 transition-transform duration-300 ease-out will-change-transform xl:static xl:h-dvh xl:w-72 xl:translate-x-0 xl:shadow-none"
>
    <div class="flex h-16 shrink-0 items-center justify-between border-b border-white/10 px-5 sm:px-6">
        <div class="flex items-center gap-2">
            <a href="{{ route('dashboard') }}" class="text-xl font-black tracking-tight text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 rounded-lg">GLP <span class="text-emerald-400">CONTROL</span></a>
            <span class="rounded-md border border-emerald-500/20 bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-black tracking-wider text-emerald-400">v{{ config('app.version') }}</span>
        </div>
        <button id="close-sidebar" type="button" class="grid h-11 w-11 place-items-center rounded-xl text-slate-300 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 xl:hidden" aria-label="Cerrar menú" aria-controls="sidebar">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>

    <nav class="min-h-0 flex-1 touch-pan-y overflow-y-auto overscroll-contain px-3 py-4 pb-[calc(1.5rem+env(safe-area-inset-bottom))] sm:px-3.5" aria-label="Navegación principal">
        @php($isFirstVisibleGroup = true)
        @foreach(config('navigation.groups', []) as $group => $items)
            @php($visibleItems = collect($items)->filter(fn ($item) => auth()->user()->can($item['permission']) && Route::has($item['route'])))
            @if($visibleItems->isNotEmpty())
                <div class="{{ $isFirstVisibleGroup ? '' : 'mt-5 xl:mt-4' }}" role="group" aria-label="{{ $group }}">
                    <p class="mb-1.5 px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $group }}</p>
                    <div class="space-y-0.5">
                        @foreach($visibleItems as $item)
                            @php($isActive = request()->routeIs(...$item['active']))
                            <a
                                class="nav-link {{ $isActive ? 'nav-active' : '' }}"
                                href="{{ route($item['route']) }}"
                                @if($isActive) aria-current="page" @endif
                            >
                                <x-icon :name="$item['icon']" class="nav-icon h-5 w-5" />
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
                @php($isFirstVisibleGroup = false)
            @endif
        @endforeach
    </nav>

    <div class="shrink-0 border-t border-white/10 p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
        <p class="truncate text-xs font-semibold text-white">{{ auth()->user()->station?->name ?? 'Sin estación' }}</p>
        <p class="mt-0.5 text-[11px] text-slate-400">GLP Control v{{ config('app.version') }}</p>
    </div>
</aside>
