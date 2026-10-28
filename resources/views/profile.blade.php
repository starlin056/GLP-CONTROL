@extends('layouts.app')
@section('title','Mi perfil · GLP Control')
@section('heading','Mi perfil')

@section('content')
@php
    $company = $user->company;
    $license = clone $company ? $company->licenses()->where('status', 'active')->latest()->first() : null;
    $totalUsers = $company ? $company->users()->count() : 0;
    $totalStations = $company ? $company->stations()->count() : 0;
    
    $cTheme = [
        'bg_light' => 'bg-emerald-50',
        'border_light' => 'border-emerald-100',
        'border_med' => 'border-emerald-200',
        'text_dark' => 'text-emerald-600',
        'text_main' => 'text-emerald-500',
    ];
    $daysRemaining = 0;
    $percent = 0;
    $isExpired = false;

    if ($license && $license->starts_at && $license->ends_at) {
        $totalDays = max(1, (int) round($license->starts_at->diffInDays($license->ends_at)));
        $rawDiff = now()->diffInDays($license->ends_at, false);
        $daysRemaining = max(0, (int) ceil($rawDiff));
        $isExpired = now()->greaterThan($license->ends_at);
        
        if ($isExpired || $daysRemaining <= 0) {
            $percent = 0;
            $daysRemaining = 0;
            $cTheme = [
                'bg_light' => 'bg-red-50',
                'border_light' => 'border-red-100',
                'border_med' => 'border-red-200',
                'text_dark' => 'text-red-600',
                'text_main' => 'text-red-500',
            ];
        } else {
            // Percent of remaining time (full green decreasing to 0% as days pass)
            $percent = (int) round(min(100, max(0, ($daysRemaining / $totalDays) * 100)));
            if ($daysRemaining <= 5) {
                $cTheme = [
                    'bg_light' => 'bg-rose-50',
                    'border_light' => 'border-rose-100',
                    'border_med' => 'border-rose-200',
                    'text_dark' => 'text-rose-600',
                    'text_main' => 'text-rose-500',
                ];
            } elseif ($daysRemaining <= 15) {
                $cTheme = [
                    'bg_light' => 'bg-amber-50',
                    'border_light' => 'border-amber-100',
                    'border_med' => 'border-amber-200',
                    'text_dark' => 'text-amber-600',
                    'text_main' => 'text-amber-500',
                ];
            }
        }
    }
@endphp

<div class="mb-7 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
    <div>
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Cuenta y seguridad</p>
        <h1 class="mt-1 text-3xl font-black text-slate-900">Mi Perfil Profesional</h1>
        <p class="mt-2 text-sm text-slate-500">Consulta tu identidad, rol corporativo y el estado de los recursos de la empresa.</p>
    </div>
</div>

<div class="grid gap-6 xl:grid-cols-[380px_1fr]">
    {{-- Panel Izquierdo: Información Personal --}}
    <aside class="h-fit rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
        <div class="flex items-center gap-4 border-b border-slate-100 pb-6">
            <div class="grid h-16 w-16 place-items-center rounded-2xl bg-gradient-to-br from-blue-100 to-blue-50 text-2xl font-black text-blue-600 shadow-sm">
                {{ strtoupper(substr($user->name, 0, 2)) }}
            </div>
            <div>
                <h2 class="text-xl font-black text-slate-900">{{ $user->name }}</h2>
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ $user->role_label }}</p>
            </div>
        </div>
        
        <dl class="mt-6 space-y-6">
            <div>
                <dt class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    Correo Electrónico
                </dt>
                <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $user->email }}</dd>
            </div>
            <div>
                <dt class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                    Empresa Asignada
                </dt>
                <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $company?->trade_name ?? $company?->legal_name ?? 'Sin asignar' }}</dd>
            </div>
            <div>
                <dt class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Estación Operativa
                </dt>
                <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $user->station?->name ?? 'Operación General / Master' }}</dd>
            </div>
            <div>
                <dt class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    Estado de la Cuenta
                </dt>
                <dd class="mt-1">
                    <span class="inline-flex items-center gap-1.5 rounded-full {{ $user->active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' }} px-2.5 py-1 text-xs font-bold">
                        <span class="h-1.5 w-1.5 rounded-full {{ $user->active ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                        {{ $user->active ? 'Activo y Verificado' : 'Suspendido / Inactivo' }}
                    </span>
                </dd>
            </div>
        </dl>
        
        <form class="mt-8" method="post" action="{{ route('logout') }}">
            @csrf
            <button class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-red-600 hover:shadow-md">
                Cerrar sesión de forma segura
            </button>
        </form>
    </aside>

    {{-- Panel Derecho: Licencia y Capacidades --}}
    <div class="space-y-6">
        @if($license)
            <section class="overflow-hidden rounded-3xl border {{ $cTheme['border_med'] }} bg-white shadow-sm">
                <div class="bg-gradient-to-r from-white {{ $cTheme['bg_light'] }} p-7 border-b {{ $cTheme['border_light'] }} flex flex-col sm:flex-row sm:items-center justify-between gap-5">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-widest {{ $cTheme['text_dark'] }}">Suscripción SaaS Activa</p>
                        <h2 class="mt-1 text-2xl font-black text-slate-900">{{ $license->name }}</h2>
                        <p class="mt-1 text-sm font-semibold text-slate-500">Plan actual de operaciones y recursos habilitados.</p>
                    </div>
                    
                    @if(!$user->is_master)
                        <div class="flex items-center gap-4 bg-white p-3.5 sm:p-4 rounded-2xl border {{ $cTheme['border_light'] }} shadow-xs shrink-0">
                            <div class="relative flex h-14 w-14 sm:h-16 sm:w-16 shrink-0 items-center justify-center">
                                <svg class="absolute inset-0 h-full w-full -rotate-90 transform" viewBox="0 0 36 36">
                                    <path class="text-slate-100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="currentColor" stroke-width="3.5"></path>
                                    <path class="{{ $cTheme['text_main'] }} transition-all duration-1000 ease-out" stroke-dasharray="{{ $percent }}, 100" stroke-linecap="round" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="currentColor" stroke-width="3.5"></path>
                                </svg>
                                <span class="text-sm sm:text-base font-black text-slate-900 tracking-tight">{{ $daysRemaining }}</span>
                            </div>
                            <div class="min-w-0">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Días Restantes</p>
                                <p class="text-xs sm:text-sm font-black {{ $cTheme['text_dark'] }}">
                                    @if($isExpired || $daysRemaining <= 0) 
                                        Licencia vencida 
                                    @elseif($daysRemaining == 1)
                                        Vence mañana
                                    @else
                                        Válida ({{ $percent }}%)
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="p-7">
                    <h3 class="text-sm font-black text-slate-800 mb-4">Límites y Uso del Sistema</h3>
                    
                    <div class="grid gap-5 sm:grid-cols-2">
                        {{-- Usuarios --}}
                        @php
                            $userPercent = (int) round(min(100, ($totalUsers / max(1, $license->max_users)) * 100));
                            $uBg = $userPercent >= 100 ? 'bg-red-500' : ($userPercent >= 80 ? 'bg-amber-500' : 'bg-blue-500');
                        @endphp
                        <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-5">
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Gestión de Usuarios</p>
                                <span class="text-sm font-black text-slate-900">{{ $totalUsers }} / {{ $license->max_users }}</span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full {{ $uBg }} rounded-full transition-all duration-700 ease-out" data-bar-width="{{ $userPercent }}"></div>
                            </div>
                            <p class="mt-2 text-[10px] font-bold text-slate-400">{{ max(0, $license->max_users - $totalUsers) }} cupos disponibles</p>
                        </div>

                        {{-- Estaciones --}}
                        @php
                            $stationPercent = (int) round(min(100, ($totalStations / max(1, $license->max_stations)) * 100));
                            $sBg = $stationPercent >= 100 ? 'bg-red-500' : ($stationPercent >= 80 ? 'bg-amber-500' : 'bg-emerald-500');
                        @endphp
                        <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-5">
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Estaciones Activas</p>
                                <span class="text-sm font-black text-slate-900">{{ $totalStations }} / {{ $license->max_stations }}</span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full {{ $sBg }} rounded-full transition-all duration-700 ease-out" data-bar-width="{{ $stationPercent }}"></div>
                            </div>
                            <p class="mt-2 text-[10px] font-bold text-slate-400">{{ max(0, $license->max_stations - $totalStations) }} estaciones disponibles</p>
                        </div>
                    </div>
                </div>
            </section>
        @else
            @if(!$user->is_master)
                <div class="rounded-3xl border border-red-200 bg-red-50 p-6 flex gap-4 items-start shadow-sm">
                    <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-red-100 text-red-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-black text-red-800">Sin Licencia Activa</h3>
                        <p class="mt-1 text-sm text-red-700">La empresa no cuenta con una licencia activa actualmente. Algunas funciones críticas del sistema pueden estar bloqueadas. Contacte con soporte Master para regularizar el estado.</p>
                    </div>
                </div>
            @endif
        @endif

        {{-- Información Adicional / Auditoría Personal --}}
        <section class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-4 mb-4">
                <div class="grid h-8 w-8 place-items-center rounded-lg bg-slate-100 text-slate-500">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                </div>
                <h3 class="text-lg font-black text-slate-900">Seguridad de Acceso</h3>
            </div>
            
            <p class="text-sm leading-6 text-slate-600">
                Tu cuenta identifica de manera única y auditable cada operación que realizas en la plataforma. 
                Nunca compartas tu contraseña ni utilices credenciales de otros usuarios. Recuerda siempre cerrar tu sesión 
                cuando abandones tu estación de trabajo.
            </p>
            
            <div class="mt-5 inline-flex items-center gap-2 rounded-xl bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-500">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                Auditoría en tiempo real activada para todas las transacciones.
            </div>
        </section>
    </div>
</div>

{{-- Sección: Manual de Usuario Interactivo y Guía de Funciones --}}
<section class="mt-10 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 bg-gradient-to-r from-slate-900 via-blue-950 to-slate-900 p-6 sm:p-8 text-white">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div>
                <div class="inline-flex items-center gap-2 rounded-full bg-blue-500/20 px-3 py-1 text-xs font-bold text-blue-300 backdrop-blur-xs border border-blue-400/30">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    Guía Operativa Oficial
                </div>
                <h2 class="mt-3 text-2xl sm:text-3xl font-black text-white tracking-tight">Manual Rápido del Sistema GLP Control</h2>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-blue-100/90 font-medium">
                    Domine los procedimientos operativos esenciales para la dispensación segura, cierres de turno, facturación fiscal e inventario.
                </p>
            </div>
            <a href="{{ route('user-manual.index') }}" class="inline-flex items-center justify-center gap-2 rounded-2xl bg-blue-600 px-6 py-3.5 text-sm font-bold text-white shadow-md transition hover:bg-blue-500 hover:shadow-lg active:scale-95 shrink-0">
                <span>Abrir Manual Completo</span>
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>

    {{-- Selector de Funciones con Pestañas Animadas --}}
    <div class="p-6 sm:p-8">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Seleccione una función para ver el procedimiento paso a paso:</p>
        
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 pb-6 border-b border-slate-100">
            <button type="button" onclick="switchGuide('despacho')" id="tab-btn-despacho" class="guide-tab-btn active flex flex-col items-center p-3.5 rounded-2xl border transition-all text-center group bg-blue-50 border-blue-300 text-blue-800 shadow-xs">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-white text-blue-600 shadow-xs group-hover:scale-110 transition-transform mb-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                </div>
                <span class="text-xs font-bold">Despacho GLP</span>
            </button>

            <button type="button" onclick="switchGuide('turnos')" id="tab-btn-turnos" class="guide-tab-btn flex flex-col items-center p-3.5 rounded-2xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 transition-all text-center group">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 shadow-xs group-hover:scale-110 transition-transform mb-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <span class="text-xs font-bold">Caja y Turnos</span>
            </button>

            <button type="button" onclick="switchGuide('ncf')" id="tab-btn-ncf" class="guide-tab-btn flex flex-col items-center p-3.5 rounded-2xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 transition-all text-center group">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 shadow-xs group-hover:scale-110 transition-transform mb-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <span class="text-xs font-bold">Facturación NCF</span>
            </button>

            <button type="button" onclick="switchGuide('tanques')" id="tab-btn-tanques" class="guide-tab-btn flex flex-col items-center p-3.5 rounded-2xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 transition-all text-center group">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 shadow-xs group-hover:scale-110 transition-transform mb-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 100-6 3 3 0 000 6z"/></svg>
                </div>
                <span class="text-xs font-bold">Tanques GLP</span>
            </button>

            <button type="button" onclick="switchGuide('clientes')" id="tab-btn-clientes" class="guide-tab-btn flex flex-col items-center p-3.5 rounded-2xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 transition-all text-center group">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 shadow-xs group-hover:scale-110 transition-transform mb-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </div>
                <span class="text-xs font-bold">Clientes / Crédito</span>
            </button>

            <button type="button" onclick="switchGuide('reportes')" id="tab-btn-reportes" class="guide-tab-btn flex flex-col items-center p-3.5 rounded-2xl border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 transition-all text-center group">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600 shadow-xs group-hover:scale-110 transition-transform mb-2">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
                <span class="text-xs font-bold">Auditoría</span>
            </button>
        </div>

        {{-- Contenedor de Contenido Animado --}}
        <div class="mt-6">
            {{-- 1. Despacho GLP --}}
            <div id="guide-panel-despacho" class="guide-panel block space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-blue-50/60 p-4 rounded-2xl border border-blue-100">
                    <div>
                        <h3 class="text-base font-black text-blue-900">Operación de Dispensador y Venta de GLP</h3>
                        <p class="text-xs text-blue-700 mt-0.5">Procedimiento normativo para la dispensación de combustible a vehículos y cilindros.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-800 shrink-0">
                        Paso a paso interactivo
                    </span>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-blue-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-blue-600 text-xs font-black text-white">1</span>
                            <h4 class="text-sm font-bold text-slate-900">Seleccionar Manguera</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            En la pantalla de despacho, elija la manguera y dispensador asignado a su turno de trabajo activo.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-blue-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-blue-600 text-xs font-black text-white">2</span>
                            <h4 class="text-sm font-bold text-slate-900">Monto o Galones</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Digite el importe en RD$ o la cantidad exacta de galones solicitada por el cliente. El sistema calcula en vivo.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-blue-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-blue-600 text-xs font-black text-white">3</span>
                            <h4 class="text-sm font-bold text-slate-900">Cobro y Ticket</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Seleccione el método de pago (Efectivo, Tarjeta o Crédito) y confirme para imprimir el recibo y registrar el corte.
                        </p>
                    </div>
                </div>
            </div>

            {{-- 2. Turnos y Caja --}}
            <div id="guide-panel-turnos" class="guide-panel hidden space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-emerald-50/60 p-4 rounded-2xl border border-emerald-100">
                    <div>
                        <h3 class="text-base font-black text-emerald-900">Apertura, Cuadre y Cierre de Turno</h3>
                        <p class="text-xs text-emerald-700 mt-0.5">Control estricto de dinero en caja, comprobantes de pago y totalizadores de mangueras.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800 shrink-0">
                        Caja Segura
                    </span>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-emerald-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-emerald-600 text-xs font-black text-white">1</span>
                            <h4 class="text-sm font-bold text-slate-900">Apertura con Fondo</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Inicie su jornada registrando el fondo inicial de cambio en efectivo. Ninguna venta puede realizarse sin turno abierto.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-emerald-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-emerald-600 text-xs font-black text-white">2</span>
                            <h4 class="text-sm font-bold text-slate-900">Arqueo Intermedio</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Supervise en cualquier momento las ventas acumuladas por medio de cobro y retire efectivo en sobre a caja fuerte.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-emerald-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-emerald-600 text-xs font-black text-white">3</span>
                            <h4 class="text-sm font-bold text-slate-900">Cierre Definitivo</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Declare el conteo físico final. El sistema calcula automáticamente sobrantes o faltantes para auditoría contable.
                        </p>
                    </div>
                </div>
            </div>

            {{-- 3. NCF Facturación --}}
            <div id="guide-panel-ncf" class="guide-panel hidden space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-purple-50/60 p-4 rounded-2xl border border-purple-100">
                    <div>
                        <h3 class="text-base font-black text-purple-900">Facturación Fiscal con Normativa DGII</h3>
                        <p class="text-xs text-purple-700 mt-0.5">Emisión de facturas con crédito fiscal (B01), consumo (B02) y secuencias fiscales automáticas.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-purple-100 px-3 py-1 text-xs font-bold text-purple-800 shrink-0">
                        Cumplimiento Fiscal
                    </span>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-purple-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-purple-600 text-xs font-black text-white">1</span>
                            <h4 class="text-sm font-bold text-slate-900">Tipo de Comprobante</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Seleccione el tipo de NCF requerido: B01 (Crédito Fiscal), B02 (Consumo), B14 (Régimen Especial) o B15 (Gubernamental).
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-purple-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-purple-600 text-xs font-black text-white">2</span>
                            <h4 class="text-sm font-bold text-slate-900">RNC y Razón Social</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Ingrese el RNC o cédula del cliente. Los datos fiscales se verifican y autocompletan directamente en pantalla.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-purple-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-purple-600 text-xs font-black text-white">3</span>
                            <h4 class="text-sm font-bold text-slate-900">Emisión y Desglose</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            El sistema numera la secuencia fiscal y desglosa ITBIS y valores netos, quedando listo para reportes 606 y 607.
                        </p>
                    </div>
                </div>
            </div>

            {{-- 4. Tanques GLP --}}
            <div id="guide-panel-tanques" class="guide-panel hidden space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-amber-50/60 p-4 rounded-2xl border border-amber-100">
                    <div>
                        <h3 class="text-base font-black text-amber-900">Monitoreo de Tanques y Recepción de GLP</h3>
                        <p class="text-xs text-amber-700 mt-0.5">Control de nivel, galones disponibles, presión de vapor y descarga de camiones cisterna.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800 shrink-0">
                        Inventario Físico
                    </span>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-amber-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-amber-600 text-xs font-black text-white">1</span>
                            <h4 class="text-sm font-bold text-slate-900">Lectura de Niveles</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Revise diariamente el medidor de porcentaje (Rotogauge o magnético) y presión PSI de cada tanque estacionario.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-amber-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-amber-600 text-xs font-black text-white">2</span>
                            <h4 class="text-sm font-bold text-slate-900">Recepción de Cisterna</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Al recibir un camión transportador, registre la conduces oficial, galones recibidos y temperatura inicial/final.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-amber-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-amber-600 text-xs font-black text-white">3</span>
                            <h4 class="text-sm font-bold text-slate-900">Conciliación de Mermas</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Compare el inventario teórico calculado por ventas con el inventario físico para detectar fugas o mermas fuera de norma.
                        </p>
                    </div>
                </div>
            </div>

            {{-- 5. Clientes / Crédito --}}
            <div id="guide-panel-clientes" class="guide-panel hidden space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-sky-50/60 p-4 rounded-2xl border border-sky-100">
                    <div>
                        <h3 class="text-base font-black text-sky-900">Cuentas por Cobrar y Clientes Corporativos</h3>
                        <p class="text-xs text-sky-700 mt-0.5">Clientes de la empresa, cotizaciones y cuentas por cobrar con límite de crédito y abonos.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-100 px-3 py-1 text-xs font-bold text-sky-800 shrink-0">
                        Cartera Crediticia
                    </span>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-sky-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-sky-600 text-xs font-black text-white">1</span>
                            <h4 class="text-sm font-bold text-slate-900">Asignar Límites</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Registre el cliente, su identificación fiscal y el tope de crédito. El saldo no se edita: sale de las facturas y los cobros.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-sky-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-sky-600 text-xs font-black text-white">2</span>
                            <h4 class="text-sm font-bold text-slate-900">Cotizar y facturar</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Convierta una cotización aprobada en factura. El crédito genera una sola cuenta por cobrar y no descuenta inventario al cotizar.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-sky-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-sky-600 text-xs font-black text-white">3</span>
                            <h4 class="text-sm font-bold text-slate-900">Cobros y Recibos</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Aplique abonos parciales o totales a facturas pendientes con emisión instantánea de recibo de ingreso.
                        </p>
                    </div>
                </div>
            </div>

            {{-- 6. Auditoría y Reportes --}}
            <div id="guide-panel-reportes" class="guide-panel hidden space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-indigo-50/60 p-4 rounded-2xl border border-indigo-100">
                    <div>
                        <h3 class="text-base font-black text-indigo-900">Auditoría en Tiempo Real y Trazabilidad</h3>
                        <p class="text-xs text-indigo-700 mt-0.5">Historial inmutable de operaciones, registro de accesos y métricas de desempeño.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-100 px-3 py-1 text-xs font-bold text-indigo-800 shrink-0">
                        Seguridad Total
                    </span>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-indigo-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-indigo-600 text-xs font-black text-white">1</span>
                            <h4 class="text-sm font-bold text-slate-900">Log de Eventos</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Cada creación, edición, cobro o anulación queda vinculada de forma indeleble al usuario con marca de tiempo e IP.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-indigo-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-indigo-600 text-xs font-black text-white">2</span>
                            <h4 class="text-sm font-bold text-slate-900">Reportes Financieros</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Exporte balances por estación, resúmenes mensuales de ventas por manguera y libros de ventas a formatos Excel o PDF.
                        </p>
                    </div>

                    <div class="p-5 rounded-2xl border border-slate-200 bg-white hover:border-indigo-300 hover:shadow-sm transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="grid h-7 w-7 place-items-center rounded-xl bg-indigo-600 text-xs font-black text-white">3</span>
                            <h4 class="text-sm font-bold text-slate-900">Alertas Operativas</h4>
                        </div>
                        <p class="text-xs leading-5 text-slate-600">
                            Reciba notificaciones automáticas ante discrepancias de cierre de turno o caídas anómalas de inventario.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Scripts para barras de progreso y pestañas interactivas del manual --}}
<script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        const applyWidths = () => {
            document.querySelectorAll('[data-bar-width]').forEach((el) => {
                const width = el.getAttribute('data-bar-width');
                if (width !== null) {
                    el.style.width = width + '%';
                }
            });
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', applyWidths);
        } else {
            applyWidths();
        }
    })();

    function switchGuide(guideId) {
        document.querySelectorAll('.guide-panel').forEach(panel => {
            panel.classList.add('hidden');
            panel.classList.remove('block');
        });

        document.querySelectorAll('.guide-tab-btn').forEach(btn => {
            btn.classList.remove('bg-blue-50', 'border-blue-300', 'text-blue-800', 'shadow-xs');
            btn.classList.add('border-slate-200', 'bg-white', 'text-slate-600');
            const iconWrap = btn.querySelector('div');
            if (iconWrap) {
                iconWrap.classList.remove('bg-white', 'text-blue-600');
                iconWrap.classList.add('bg-slate-100', 'text-slate-600');
            }
        });

        const activePanel = document.getElementById('guide-panel-' + guideId);
        if (activePanel) {
            activePanel.classList.remove('hidden');
            activePanel.classList.add('block');
        }

        const activeBtn = document.getElementById('tab-btn-' + guideId);
        if (activeBtn) {
            activeBtn.classList.remove('border-slate-200', 'bg-white', 'text-slate-600');
            activeBtn.classList.add('bg-blue-50', 'border-blue-300', 'text-blue-800', 'shadow-xs');
            const iconWrap = activeBtn.querySelector('div');
            if (iconWrap) {
                iconWrap.classList.remove('bg-slate-100', 'text-slate-600');
                iconWrap.classList.add('bg-white', 'text-blue-600');
            }
        }
    }
</script>
@endsection
