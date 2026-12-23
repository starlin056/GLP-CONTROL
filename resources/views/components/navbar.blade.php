@php($recentNotifications = auth()->user()->unreadNotifications()->latest()->limit(6)->get())
@php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
<header class="sticky top-0 z-30 flex min-h-16 items-center justify-between gap-2 border-b border-slate-200 bg-white/95 px-3 py-2 backdrop-blur sm:px-6 lg:px-8">
    <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
        <button id="open-sidebar" type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-slate-600 transition hover:bg-slate-100 hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 xl:hidden" aria-label="Abrir menú" aria-controls="sidebar" aria-expanded="false">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <div class="min-w-0 flex-1"><p class="truncate text-sm font-bold text-slate-800 sm:text-base">@yield('heading', 'Panel principal')</p><p class="hidden truncate text-xs text-slate-500 md:block">GLP Control <span class="font-semibold text-slate-400">v{{ config('app.version') }}</span> · {{ auth()->user()->station?->name ?? 'Estación' }}</p></div>
    </div>
    <div class="flex shrink-0 items-center justify-end gap-1 sm:gap-2">
        @if(!auth()->user()->is_master && isset($licenseHealth) && $licenseHealth['has_license'])
            <div class="relative" id="license-indicator-wrapper"
                 data-ends-at="{{ $licenseHealth['ends_at_timestamp'] ?? '' }}"
                 data-starts-at="{{ $licenseHealth['starts_at_timestamp'] ?? '' }}"
                 data-is-expired="{{ $licenseHealth['is_expired'] ? '1' : '0' }}">
                <button id="license-menu-button" type="button" class="group flex items-center gap-1.5 rounded-full border {{ $licenseHealth['pill_container_class'] }} px-2 py-1.5 text-xs font-bold transition shadow-xs hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 sm:gap-2 sm:px-3 btn-touch-target" aria-expanded="false" aria-controls="license-popover" aria-label="Estado de licencia: {{ $licenseHealth['countdown_text'] }} ({{ round($licenseHealth['progress_percent']) }}% restante)">
                    {{-- Círculo dinámico de progreso SVG que se va vaciando conforme pasan los días --}}
                    <span class="relative flex items-center justify-center flex-none">
                        <svg class="h-[18px] w-[18px] -rotate-90 flex-none" viewBox="0 0 24 24" aria-hidden="true">
                            {{-- Círculo de guía/fondo (track) para ver el aro completo conforme se vacía --}}
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" fill="none" class="{{ $licenseHealth['track_class'] }}" />
                            {{-- Arco dinámico que va bajando a medida que pasan los días hasta quedar vacío --}}
                            <circle id="license-progress-circle" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" fill="none" stroke-linecap="round"
                                class="{{ $licenseHealth['progress_class'] }} transition-all duration-700 ease-out"
                                stroke-dasharray="56.55"
                                stroke-dashoffset="{{ $licenseHealth['dash_offset'] }}" />
                        </svg>
                        <span class="sr-only {{ $licenseHealth['ring_class'] }}"></span>
                    </span>
                    <span id="license-countdown-text" class="{{ $licenseHealth['text_class'] }} hidden lg:inline truncate tracking-tight font-bold">{{ $licenseHealth['countdown_text'] }}</span>
                    @if(isset($licenseHealth['fiscal_usage']))
                        <span class="hidden 2xl:inline-flex items-center gap-1 rounded-full bg-slate-200/80 px-2 py-0.5 text-[11px] font-black text-slate-800" title="Comprobantes fiscales válidos DGII este ciclo: {{ $licenseHealth['fiscal_usage']['used'] }} de {{ $licenseHealth['fiscal_usage']['included'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $licenseHealth['fiscal_usage']['is_limit_reached'] ? 'bg-rose-500' : 'bg-emerald-500' }}"></span>
                            <span>{{ number_format($licenseHealth['fiscal_usage']['used']) }}/{{ number_format($licenseHealth['fiscal_usage']['included']) }} e-CF</span>
                        </span>
                    @endif
                </button>
                <div id="license-popover" class="absolute right-0 mt-2 hidden w-[min(22rem,calc(100vw-1rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl z-40">
                    <div class="border-b border-slate-100 bg-slate-50/80 p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Estado de Licencia</span>
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-extrabold {{ $licenseHealth['badge_class'] }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $licenseHealth['dot_class'] }}"></span>
                                {{ $licenseHealth['label'] }}
                            </span>
                        </div>
                        <h3 class="mt-2 text-base font-bold text-slate-900">{{ $licenseHealth['plan_name'] }}</h3>
                        <p class="text-xs text-slate-500">Vigencia hasta: <strong class="text-slate-700">{{ $licenseHealth['ends_at_formatted'] }}</strong> ({{ $licenseHealth['ends_at_human'] }})</p>
                    </div>
                    <div class="p-4 space-y-3.5">
                        {{-- Medidor visual del tiempo restante y progreso del círculo --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3 flex items-center gap-3">
                            <div class="relative flex items-center justify-center flex-none">
                                <svg class="h-11 w-11 -rotate-90 flex-none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.6" fill="none" class="{{ $licenseHealth['track_class'] }}" />
                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.6" fill="none" stroke-linecap="round"
                                        class="{{ $licenseHealth['progress_class'] }} transition-all duration-700 ease-out"
                                        stroke-dasharray="56.55"
                                        stroke-dashoffset="{{ $licenseHealth['dash_offset'] }}" />
                                </svg>
                                <span class="absolute text-[10px] font-black {{ $licenseHealth['text_class'] }}">
                                    {{ round($licenseHealth['progress_percent']) }}%
                                </span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-bold text-slate-800">{{ $licenseHealth['countdown_text'] }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">El círculo verde va vaciándose a medida que transcurren los días.</p>
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-600">Días restantes:</span>
                            <span class="font-bold {{ $licenseHealth['text_class'] }} text-sm">{{ $licenseHealth['days_remaining'] }} días</span>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 pt-2.5 text-xs text-slate-500">
                            <span>Asientos en uso:</span>
                            <span class="font-bold text-slate-700">{{ $licenseHealth['occupied_seats'] }} / {{ $licenseHealth['max_users'] }} usuarios</span>
                        </div>

                        {{-- Cupo de e-CF del plan ante la DGII --}}
                        @if(isset($licenseHealth['fiscal_usage']))
                            @php($fu = $licenseHealth['fiscal_usage'])
                            <div class="rounded-xl border border-blue-100 bg-gradient-to-br from-blue-50/70 to-indigo-50/40 p-3 space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-bold text-slate-800 flex items-center gap-1.5">
                                        <span class="text-blue-600">🧾</span> e-CF del Plan (DGII):
                                    </span>
                                    <span class="font-black {{ $fu['is_limit_reached'] ? 'text-rose-600' : 'text-slate-900' }} text-sm">
                                        {{ number_format($fu['used']) }} / {{ number_format($fu['included']) }}
                                    </span>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-slate-200">
                                    <div class="h-full rounded-full transition-all duration-500 {{ $fu['is_limit_reached'] ? 'bg-rose-500' : ($fu['included_percent'] >= 80 ? 'bg-amber-500' : 'bg-emerald-500') }}"
                                         style="width: {{ $fu['included_percent'] }}%"></div>
                                </div>
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="text-slate-600">Disponibles: <strong class="text-slate-900 font-bold">{{ number_format($fu['remaining']) }}</strong> e-CF</span>
                                    @if($fu['extra'] > 0)
                                        <span class="font-black text-rose-600">+{{ number_format($fu['extra']) }} excedente(s)</span>
                                    @else
                                        <span class="text-slate-400 text-[10px]">Reinicia a 0 al renovar</span>
                                    @endif
                                </div>
                                @if($fu['warning_message'])
                                    <p class="rounded-lg bg-amber-100/80 border border-amber-200 p-2 text-[10px] font-semibold text-amber-900">
                                        {{ $fu['warning_message'] }}
                                    </p>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="border-t border-slate-100 bg-slate-50 p-3">
                        <a href="{{ route('license.pay') }}" class="block w-full rounded-xl bg-blue-600 px-4 py-2.5 text-center text-xs font-bold text-white shadow-xs transition hover:bg-blue-700">
                            Pagar o Renovar Licencia →
                        </a>
                    </div>
                </div>
            </div>
        @elseif(auth()->user()->is_master)
            <div class="hidden sm:flex items-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-800">
                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                <span>Master SaaS</span>
            </div>
        @endif
        <button type="button" class="open-system-updates-btn relative inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-indigo-200/90 bg-indigo-50/70 px-2.5 text-xs font-bold text-indigo-700 shadow-xs transition hover:bg-indigo-100/80 hover:border-indigo-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer" title="Ver Novedades y Próximas Mejoras del Sistema" aria-label="Ver Novedades del Sistema">
            <span class="relative flex h-2 w-2 flex-none">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-indigo-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-indigo-600"></span>
            </span>
            <span class="hidden 2xl:inline">Novedades</span>
            <span class="hidden rounded bg-indigo-600/10 px-1 py-0.2 text-[10px] font-black text-indigo-700 xl:inline">v{{ config('app.version') }}</span>
        </button>
        <div class="relative">
            <button id="global-search-button" type="button" class="grid h-10 w-10 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" aria-expanded="false" aria-controls="global-search-panel" aria-label="Buscar">
                <x-icon name="search" class="h-5 w-5"/>
            </button>
            <div id="global-search-panel" class="fixed z-[80] hidden w-[min(24rem,calc(100vw-1rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                <div class="border-b border-slate-100 px-4 py-3">
                    <label for="global-search-input" class="sr-only">Buscar en el sistema</label>
                    <input id="global-search-input" type="search" autocomplete="off" placeholder="Buscar pantallas, clientes, ventas…" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20" data-search-url="{{ route('search') }}">
                    <p class="mt-2 text-[11px] text-slate-400">Atajo: <kbd class="rounded bg-slate-100 px-1 font-mono">/</kbd> · mínimo 2 caracteres</p>
                </div>
                <div id="global-search-results" class="max-h-[min(20rem,50vh)] overflow-y-auto px-2 py-2 text-sm" role="listbox" aria-live="polite">
                    <p class="px-2 py-6 text-center text-xs text-slate-400">Escriba para buscar módulos y registros permitidos por su rol.</p>
                </div>
            </div>
        </div>
        <div class="relative">
            <button id="notification-menu-button" type="button" class="relative grid h-10 w-10 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" aria-expanded="false" aria-controls="notification-menu" aria-label="Notificaciones">
                <x-icon name="notification" class="h-5 w-5"/>
                @if($unreadNotificationCount)<span class="absolute right-1 top-1 grid min-h-4 min-w-4 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-black text-white">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>@endif
            </button>
            <div id="notification-menu" class="absolute right-0 mt-2 hidden w-[min(20rem,calc(100vw-1rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><div><p class="font-bold text-slate-900">Notificaciones</p><p class="text-xs text-slate-500">Alertas operativas y recordatorios</p></div>@if($recentNotifications->isNotEmpty())<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="text-xs font-bold text-blue-600 hover:underline">Marcar leídas</button></form>@endif</div>
                @forelse($recentNotifications as $notification)
                    <form method="post" action="{{ route('notifications.read', $notification->id) }}" class="border-b border-slate-50">@csrf<button class="w-full px-4 py-3 text-left hover:bg-blue-50"><p class="text-sm font-bold text-slate-800">{{ data_get($notification->data, 'title', 'Aviso del sistema') }}</p><p class="mt-1 text-xs text-slate-500">{{ data_get($notification->data, 'message', '') }}</p>@if(data_get($notification->data, 'current_gallons') !== null)<p class="mt-1 text-[11px] font-semibold text-amber-700">Actual: {{ number_format((float) data_get($notification->data, 'current_gallons'), 2) }} gal · Pedido: {{ number_format((float) data_get($notification->data, 'reorder_point_gallons'), 2) }} gal</p>@elseif(data_get($notification->data, 'due_date'))<p class="mt-1 text-[11px] text-slate-400">Vence: {{ data_get($notification->data, 'due_date') }}</p>@endif</button></form>
                @empty
                    <div class="px-4 py-8 text-center"><p class="text-sm font-semibold text-slate-600">Todo está al día</p><p class="mt-1 text-xs text-slate-400">Aquí aparecerán los recordatorios importantes.</p></div>
                @endforelse
                @can('maintenance.view')
                    <a href="{{ route('maintenance.index') }}" class="block bg-slate-50 px-4 py-3 text-center text-xs font-bold text-blue-600 hover:bg-blue-100">Ver agenda de mantenimiento</a>
                @endcan
            </div>
        </div>
        <div class="relative">
            <button id="profile-menu-button" type="button" class="flex items-center gap-2 rounded-xl p-1.5 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 sm:gap-2.5 sm:p-2" aria-expanded="false" aria-controls="profile-menu" aria-label="Abrir menú de usuario"><span class="hidden text-right sm:block"><span class="block max-w-[10rem] truncate text-sm font-bold text-slate-800">{{ auth()->user()->name }}</span><span class="block text-xs capitalize text-slate-500">{{ auth()->user()->role_label }}</span></span><span class="grid h-9 w-9 place-items-center rounded-full border border-blue-700 bg-blue-600 text-white shadow-sm shadow-blue-600/30 sm:h-10 sm:w-10"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 7.5a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.1a7.5 7.5 0 0 1 15 0 17.9 17.9 0 0 1-15 0Z"/></svg></span><svg id="profile-menu-chevron" class="hidden h-4 w-4 flex-none text-slate-400 transition-transform duration-200 sm:block" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            <div id="profile-menu" class="absolute right-0 mt-2 hidden w-56 rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                <div class="border-b border-slate-100 px-3 py-2"><p class="font-semibold">{{ auth()->user()->name }}</p><p class="text-xs text-slate-500">{{ auth()->user()->role_label }}</p></div>
                @can('profile.view')
                    <a href="{{ route('profile') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" @if(request()->routeIs('profile')) aria-current="page" @endif><x-icon name="profile" class="h-4 w-4"/>Mi perfil</a>
                @endcan
                <a href="{{ route('user-manual.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"><x-icon name="manual" class="h-4 w-4 text-emerald-600"/>Manual de usuario</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500"><x-icon name="logout" class="h-4 w-4"/>Cerrar sesión</button></form>
            </div>
        </div>
    </div>
</header>
