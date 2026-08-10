@php($recentNotifications = auth()->user()->unreadNotifications()->latest()->limit(6)->get())
@php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
<header class="sticky top-0 z-30 flex h-20 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-8">
    <div class="flex items-center gap-3">
        <button id="open-sidebar" type="button" class="grid h-11 w-11 place-items-center rounded-xl text-slate-600 transition hover:bg-slate-100 hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 xl:hidden" aria-label="Abrir menú" aria-controls="sidebar" aria-expanded="false">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <div><p class="text-sm font-bold text-slate-800">@yield('heading', 'Panel principal')</p><p class="text-xs text-slate-500">GLP Control · {{ auth()->user()->station?->name ?? 'Estación' }}</p></div>
    </div>
    <div class="flex items-center gap-2">
        <div class="relative">
            <button id="notification-menu-button" class="relative grid h-11 w-11 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-blue-600" aria-expanded="false" aria-label="Notificaciones">
                <x-icon name="notification" class="h-5 w-5"/>
                @if($unreadNotificationCount)<span class="absolute right-1 top-1 grid min-h-4 min-w-4 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-black text-white">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>@endif
            </button>
            <div id="notification-menu" class="absolute right-0 mt-2 hidden w-[min(20rem,calc(100vw-1rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><div><p class="font-bold text-slate-900">Notificaciones</p><p class="text-xs text-slate-500">Recordatorios de mantenimiento</p></div>@if($recentNotifications->isNotEmpty())<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="text-xs font-bold text-blue-600 hover:underline">Marcar leídas</button></form>@endif</div>
                @forelse($recentNotifications as $notification)
                    <form method="post" action="{{ route('notifications.read', $notification->id) }}" class="border-b border-slate-50">@csrf<button class="w-full px-4 py-3 text-left hover:bg-blue-50"><p class="text-sm font-bold text-slate-800">{{ data_get($notification->data, 'title', 'Aviso del sistema') }}</p><p class="mt-1 text-xs text-slate-500">{{ data_get($notification->data, 'message', '') }}</p>@if(data_get($notification->data, 'current_gallons') !== null)<p class="mt-1 text-[11px] font-semibold text-amber-700">Actual: {{ number_format((float) data_get($notification->data, 'current_gallons'), 2) }} gal · Pedido: {{ number_format((float) data_get($notification->data, 'reorder_point_gallons'), 2) }} gal</p>@elseif(data_get($notification->data, 'due_date'))<p class="mt-1 text-[11px] text-slate-400">Vence: {{ data_get($notification->data, 'due_date') }}</p>@endif</button></form>
                @empty
                    <div class="px-4 py-8 text-center"><p class="text-sm font-semibold text-slate-600">Todo está al día</p><p class="mt-1 text-xs text-slate-400">Aquí aparecerán los recordatorios importantes.</p></div>
                @endforelse
                <a href="{{ route('maintenance.index') }}" class="block bg-slate-50 px-4 py-3 text-center text-xs font-bold text-blue-600 hover:bg-blue-100">Ver agenda de mantenimiento</a>
            </div>
        </div>
        <div class="relative">
            <button id="profile-menu-button" class="flex items-center gap-3 rounded-xl p-2 hover:bg-slate-100" aria-expanded="false" aria-controls="profile-menu" aria-label="Abrir menú de usuario"><span class="hidden text-right sm:block"><span class="block text-sm font-bold text-slate-800">{{ auth()->user()->name }}</span><span class="block text-xs capitalize text-slate-500">{{ auth()->user()->role_label }}</span></span><span class="grid h-10 w-10 place-items-center rounded-full border border-blue-200 bg-blue-50 text-blue-700"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 7.5a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.1a7.5 7.5 0 0 1 15 0 17.9 17.9 0 0 1-15 0Z"/></svg></span><svg id="profile-menu-chevron" class="h-4 w-4 flex-none text-slate-400 transition-transform duration-200" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            <div id="profile-menu" class="absolute right-0 mt-2 hidden w-56 rounded-xl border border-slate-200 bg-white p-2 shadow-xl"><div class="border-b border-slate-100 px-3 py-2"><p class="font-semibold">{{ auth()->user()->name }}</p><p class="text-xs text-slate-500">{{ auth()->user()->role_label }}</p></div><a href="{{ route('profile') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50"><x-icon name="profile" class="h-4 w-4"/>Mi perfil</a><form method="post" action="{{ route('logout') }}">@csrf<button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50"><x-icon name="logout" class="h-4 w-4"/>Cerrar sesión</button></form></div>
        </div>
    </div>
</header>
