@extends('layouts.master')
@section('title', 'Panel Master · GLP Control')
@section('heading', 'Panel de Control Master')

@section('content')
<div class="space-y-7">
    {{-- Barra superior de KPIs ejecutivos --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:shadow-sm">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Empresas SaaS</span>
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-blue-50 text-blue-600 font-bold text-xs">🏢</span>
            </div>
            <p class="mt-2 text-3xl font-black text-slate-900">{{ $companies }}</p>
            <p class="mt-1 text-xs font-semibold text-emerald-600">{{ $activeCompanies }} activas en plataforma</p>
        </article>

        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:shadow-sm">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Licencias Activas</span>
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-600 font-bold text-xs">🛡️</span>
            </div>
            <p class="mt-2 text-3xl font-black text-slate-900">{{ $activeLicenses }} <span class="text-sm font-semibold text-slate-400">/ {{ $totalLicenses }}</span></p>
            <p class="mt-1 text-xs font-semibold text-slate-500">{{ $optimalLicenses }} óptimas · {{ $warningLicenses + $criticalLicenses }} por vencer</p>
        </article>

        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:shadow-sm">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Asientos en Uso</span>
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-indigo-50 text-indigo-600 font-bold text-xs">👥</span>
            </div>
            <p class="mt-2 text-3xl font-black text-slate-900">{{ $totalOccupiedSeats }} <span class="text-sm font-semibold text-slate-400">/ {{ $totalSeatsCapacity }}</span></p>
            <div class="mt-2 w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                <div class="bg-indigo-600 h-1.5 rounded-full w-0 transition-all duration-700" data-bar-width="{{ min(100, $seatOccupancyPercent) }}"></div>
            </div>
        </article>

        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:shadow-sm">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Recaudado</span>
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-600 font-bold text-xs">💵</span>
            </div>
            <p class="mt-2 text-2xl font-black text-slate-900">RD$ {{ number_format($totalPaidRevenue, 2) }}</p>
            <p class="mt-1 text-xs font-semibold text-slate-500">Órdenes confirmadas</p>
        </article>

        <article class="rounded-2xl border {{ $pendingTransfersCount > 0 ? 'border-amber-300 bg-amber-50/60' : 'border-slate-200 bg-white' }} p-5 shadow-xs transition hover:shadow-sm">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-xs font-bold uppercase tracking-wider {{ $pendingTransfersCount > 0 ? 'text-amber-800' : 'text-slate-500' }}">Por Revisar</span>
                <span class="grid h-8 w-8 place-items-center rounded-lg {{ $pendingTransfersCount > 0 ? 'bg-amber-200 text-amber-900 font-black' : 'bg-slate-100 text-slate-600' }} text-xs">⚡</span>
            </div>
            <p class="mt-2 text-3xl font-black {{ $pendingTransfersCount > 0 ? 'text-amber-900' : 'text-slate-900' }}">{{ $pendingTransfersCount }}</p>
            @if($pendingTransfersCount > 0)
                <a href="{{ route('master.payments.index') }}?status=pending_review" class="mt-1 inline-block text-xs font-bold text-amber-800 underline hover:text-amber-900">Revisar transferencias →</a>
            @else
                <p class="mt-1 text-xs font-semibold text-slate-500">Todo al día</p>
            @endif
        </article>
    </div>

    {{-- Gráficos de Rendimiento Visual en SVG Nativo (100% compatibles con CSP) --}}
    <div class="grid gap-6 lg:grid-cols-12">
        {{-- Gráfico 1: Tendencia de Nuevas Licencias e Ingresos (Últimos 6 Meses) --}}
        <section class="lg:col-span-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-black text-slate-900">Rendimiento Histórico (Últimos 6 Meses)</h2>
                    <p class="text-xs text-slate-500">Evolución mensual de licencias creadas/renovadas y volumen facturado</p>
                </div>
                <div class="flex items-center gap-4 text-xs font-bold">
                    <span class="flex items-center gap-1.5 text-blue-600">
                        <span class="h-3 w-3 rounded-md bg-blue-600"></span> Licencias
                    </span>
                    <span class="flex items-center gap-1.5 text-emerald-600">
                        <span class="h-3 w-3 rounded-md bg-emerald-500"></span> Ingresos (RD$)
                    </span>
                </div>
            </div>

            {{-- Contenedor del gráfico de barras SVG --}}
            <div class="mt-6">
                <div class="grid grid-cols-6 gap-2 sm:gap-4 items-end h-56 pt-6 px-2 border-b border-slate-200">
                    @foreach($monthsTrend as $month)
                        <div class="flex flex-col items-center h-full justify-end group">
                            {{-- Tooltip emergente al pasar el mouse --}}
                            <div class="opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none mb-2 text-center">
                                <span class="rounded-lg bg-slate-900 px-2 py-1 text-[11px] font-bold text-white shadow-md whitespace-nowrap">
                                    {{ $month['licenses_count'] }} lic. · RD$ {{ $month['revenue_formatted'] }}
                                </span>
                            </div>

                            {{-- Monto del mes --}}
                            <span class="mb-1 text-[10px] font-black {{ $month['revenue'] > 0 ? 'text-emerald-600' : 'text-slate-300' }}">
                                {{ $month['revenue'] > 0 ? number_format($month['revenue'], 0) : '—' }}
                            </span>

                            {{-- Barras duales --}}
                            <div class="flex items-end gap-1.5 w-full justify-center h-44">
                                {{-- Barra de pagos/licencias --}}
                                <div
                                    class="w-4 sm:w-6 h-0 bg-gradient-to-t from-blue-600 to-blue-400 rounded-t-md transition-all duration-700 hover:brightness-110 shadow-xs"
                                    data-bar-height="{{ $month['licenses_count'] > 0 ? max(6, $month['bar_percent']) : 2 }}"
                                    title="{{ $month['licenses_count'] }} pagos/licencias"
                                ></div>
                                {{-- Barra de ingresos --}}
                                <div
                                    class="w-4 sm:w-6 h-0 bg-gradient-to-t from-emerald-600 to-emerald-400 rounded-t-md transition-all duration-700 hover:brightness-110 shadow-xs"
                                    data-bar-height="{{ $month['revenue'] > 0 ? max(6, $month['revenue_percent']) : 2 }}"
                                    title="RD$ {{ $month['revenue_formatted'] }}"
                                ></div>
                            </div>

                            {{-- Etiqueta del mes --}}
                            <span class="mt-3 text-xs font-bold text-slate-600 uppercase">{{ $month['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 flex justify-between text-[11px] text-slate-400 px-2">
                    <span>Mes anterior (-5 meses)</span>
                    <span>Mes actual</span>
                </div>
            </div>
        </section>

        {{-- Gráfico 2: Distribución y Salud de Licencias (Donut / Radial SVG) --}}
        <section class="lg:col-span-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm flex flex-col justify-between">
            <div class="border-b border-slate-100 pb-4">
                <h2 class="text-lg font-black text-slate-900">Salud de Licencias</h2>
                <p class="text-xs text-slate-500">Distribución porcentual por estado</p>
            </div>

            @php
                $optPercent = $totalLicenses > 0 ? round(($optimalLicenses / $totalLicenses) * 100, 1) : 0;
                $warnPercent = $totalLicenses > 0 ? round((($warningLicenses + $criticalLicenses) / $totalLicenses) * 100, 1) : 0;
                $expPercent = $totalLicenses > 0 ? round(($expiredLicenses / $totalLicenses) * 100, 1) : 0;
                $suspPercent = $totalLicenses > 0 ? round(($suspendedLicenses / $totalLicenses) * 100, 1) : 0;
            @endphp

            <div class="my-6 flex flex-col items-center justify-center">
                {{-- Donut SVG --}}
                <div class="relative flex items-center justify-center">
                    <svg class="h-36 w-36 -rotate-90" viewBox="0 0 36 36">
                        {{-- Fondo --}}
                        <circle cx="18" cy="18" r="14" fill="none" stroke="#f1f5f9" stroke-width="3.5" />
                        {{-- Óptimas (Verde) --}}
                        <circle cx="18" cy="18" r="14" fill="none" stroke="#10b981" stroke-width="3.5"
                                stroke-dasharray="{{ $optPercent * 0.88 }} 88" stroke-dashoffset="0" />
                        {{-- Por vencer (Ámbar) --}}
                        <circle cx="18" cy="18" r="14" fill="none" stroke="#f59e0b" stroke-width="3.5"
                                stroke-dasharray="{{ $warnPercent * 0.88 }} 88" stroke-dashoffset="-{{ $optPercent * 0.88 }}" />
                        {{-- Vencidas (Rojo) --}}
                        <circle cx="18" cy="18" r="14" fill="none" stroke="#ef4444" stroke-width="3.5"
                                stroke-dasharray="{{ $expPercent * 0.88 }} 88" stroke-dashoffset="-{{ ($optPercent + $warnPercent) * 0.88 }}" />
                    </svg>
                    <div class="absolute text-center">
                        <span class="block text-2xl font-black text-slate-900">{{ $totalLicenses }}</span>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total</span>
                    </div>
                </div>
            </div>

            {{-- Leyenda con conteos --}}
            <div class="space-y-2 text-xs font-semibold">
                <div class="flex items-center justify-between p-1.5 rounded-lg bg-emerald-50 text-emerald-900">
                    <span class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span> Óptimas (>15 días)
                    </span>
                    <b>{{ $optimalLicenses }} ({{ $optPercent }}%)</b>
                </div>
                <div class="flex items-center justify-between p-1.5 rounded-lg bg-amber-50 text-amber-900">
                    <span class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span> Por vencer (≤15 días)
                    </span>
                    <b>{{ $warningLicenses + $criticalLicenses }} ({{ $warnPercent }}%)</b>
                </div>
                <div class="flex items-center justify-between p-1.5 rounded-lg bg-red-50 text-red-900">
                    <span class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-red-500"></span> Vencidas / Expiradas
                    </span>
                    <b>{{ $expiredLicenses }} ({{ $expPercent }}%)</b>
                </div>
            </div>
        </section>
    </div>

    {{-- Acciones Rápidas del Master --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="border-b border-slate-100 pb-4">
            <h2 class="text-lg font-black text-slate-900">Centro de Operaciones Rápidas</h2>
            <p class="text-xs text-slate-500">Accesos directos para la administración ágil de clientes y licencias</p>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a href="{{ route('master.companies.index') }}" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition hover:bg-blue-50 hover:border-blue-200 group">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-blue-600 text-white font-black text-sm group-hover:scale-105 transition">🏢</span>
                <div>
                    <strong class="block text-sm font-bold text-slate-900 group-hover:text-blue-700">Crear Empresa</strong>
                    <span class="text-xs text-slate-500">Alta inicial y administrador</span>
                </div>
            </a>

            <a href="{{ route('master.licenses.index') }}" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition hover:bg-emerald-50 hover:border-emerald-200 group">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-600 text-white font-black text-sm group-hover:scale-105 transition">🛡️</span>
                <div>
                    <strong class="block text-sm font-bold text-slate-900 group-hover:text-emerald-700">Gestionar Licencias</strong>
                    <span class="text-xs text-slate-500">Renovaciones rápidas y cupos</span>
                </div>
            </a>

            <a href="{{ route('master.payments.index') }}" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition hover:bg-amber-50 hover:border-amber-200 group">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-amber-500 text-white font-black text-sm group-hover:scale-105 transition">💳</span>
                <div>
                    <strong class="block text-sm font-bold text-slate-900 group-hover:text-amber-800">Órdenes y Pagos</strong>
                    <span class="text-xs text-slate-500">{{ $pendingTransfersCount }} pendientes de validar</span>
                </div>
            </a>

            <a href="{{ route('master.audit.index') }}" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition hover:bg-purple-50 hover:border-purple-200 group">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-purple-600 text-white font-black text-sm group-hover:scale-105 transition">📋</span>
                <div>
                    <strong class="block text-sm font-bold text-slate-900 group-hover:text-purple-700">Auditoría Global</strong>
                    <span class="text-xs text-slate-500">Trazabilidad criptográfica</span>
                </div>
            </a>
        </div>
    </section>

    <section class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">Distribución por plan</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse($planDistribution as $plan)
                    <li class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                        <span class="font-bold text-slate-800">{{ $plan->name }}</span>
                        <span class="text-slate-500">{{ $plan->active_companies_count }} empresas</span>
                    </li>
                @empty
                    <li class="text-slate-500">No hay planes comerciales.</li>
                @endforelse
            </ul>
        </div>
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">Empresas sobre el límite de usuarios</h2>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse($overLimitCompanies as $license)
                    <li class="rounded-xl bg-amber-50 px-3 py-2 text-amber-900">{{ $license->company->legal_name }} · {{ $license->occupied_seats_count }}/{{ $license->max_users }}</li>
                @empty
                    <li class="text-slate-500">Ninguna empresa activa supera los usuarios de su licencia.</li>
                @endforelse
            </ul>
        </div>
    </section>

    {{-- Mesa de Licencias Próximas a Vencer (con scroll horizontal y renovación en 1 clic) --}}
    <section class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 p-6">
            <div>
                <h2 class="text-lg font-black text-slate-900">Vencimientos Críticos en los Próximos 30 Días</h2>
                <p class="text-xs text-slate-500">Renueve licencias al instante con 1 clic sin necesidad de formularios largos</p>
            </div>
            <a href="{{ route('master.licenses.index') }}?status=expiring_soon" class="text-xs font-bold text-blue-600 hover:underline">
                Ver todas las licencias por vencer →
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm" data-responsive-table>
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 border-b border-slate-100">
                    <tr>
                        <th class="px-6 py-3 font-bold">Empresa</th>
                        <th class="px-6 py-3 font-bold">Plan / Licencia</th>
                        <th class="px-6 py-3 font-bold">Vigencia hasta</th>
                        <th class="px-6 py-3 font-bold">Días Restantes</th>
                        <th class="px-6 py-3 font-bold text-right">Renovación Rápida</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($expiringLicenses as $license)
                        @php
                            $daysLeft = (int) max(0, ceil(now()->floatDiffInDays($license->ends_at, false)));
                            $isUrgent = $daysLeft <= 5;
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-6 py-4">
                                <strong class="block text-slate-900">{{ $license->company->trade_name ?: $license->company->legal_name }}</strong>
                                <span class="text-xs text-slate-500">RNC: {{ $license->company->tax_id ?: 'S/D' }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="font-bold text-slate-800">{{ $license->name }}</span>
                                <span class="block text-xs text-slate-500">{{ $license->assignments->where('status','active')->count() }}/{{ $license->max_users }} usuarios</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="font-semibold text-slate-700">{{ $license->ends_at->format('d/m/Y') }}</span>
                                <span class="block text-xs text-slate-400">{{ $license->ends_at->diffForHumans() }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-black {{ $isUrgent ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $isUrgent ? 'bg-red-500 animate-ping' : 'bg-amber-500' }}"></span>
                                    {{ $daysLeft }} {{ $daysLeft === 1 ? 'día' : 'días' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="inline-flex items-center gap-2">
                                    {{-- Botón rápido +30 días --}}
                                    <form method="post" action="{{ route('master.licenses.quick-renew', $license) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="extension" value="30_days">
                                        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 hover:border-slate-400 transition shadow-2xs" title="Extender 30 días">
                                            +30d
                                        </button>
                                    </form>
                                    {{-- Botón rápido +1 año --}}
                                    <form method="post" action="{{ route('master.licenses.quick-renew', $license) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="extension" value="1_year">
                                        <button type="submit" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-700 transition shadow-2xs" title="Extender 1 año">
                                            +1 Año
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm font-semibold text-slate-500">
                                ✓ No hay licencias con vencimiento próximo en los siguientes 30 días. Todas las empresas operan normalmente.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
