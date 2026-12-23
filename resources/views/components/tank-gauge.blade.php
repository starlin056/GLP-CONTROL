@props([
    'gauge',
    'variant' => 'full',
    'ctaUrl' => null,
    'ctaLabel' => null,
])

@php
    $isConfigured = (bool) ($gauge['is_configured'] ?? false);
    $status = $gauge['status'] ?? 'unconfigured';
    $displayStatus = $gauge['display_status'] ?? $status;
    $statusLabel = $gauge['status_label'] ?? 'Sin configurar';
    $level = round((float) ($gauge['level_percent'] ?? 0), 2);
    $current = (float) ($gauge['current_gallons'] ?? 0);
    $capacity = (float) ($gauge['operational_capacity_gallons'] ?? 0);
    $reserve = (float) ($gauge['minimum_reserve_gallons'] ?? 0);
    $reorder = (float) ($gauge['reorder_point_gallons'] ?? 0);
    $saleable = (float) ($gauge['saleable_gallons'] ?? 0);
    $reservePct = (float) ($gauge['reserve_percent'] ?? 0);
    $reorderPct = (float) ($gauge['reorder_percent'] ?? 0);
    $physical = $gauge['physical_gallons'] ?? null;
    $physicalAt = $gauge['physical_at'] ?? null;
    $difference = $gauge['difference_gallons'] ?? null;

    $liquidClass = match ($displayStatus) {
        'unconfigured' => 'tank-liquid--unconfigured',
        'empty' => 'tank-liquid--empty',
        'critical' => 'tank-liquid--critical',
        'low' => 'tank-liquid--low',
        default => 'tank-liquid--normal',
    };

    $badgeClass = match ($displayStatus) {
        'normal' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'low' => 'border-amber-300 bg-amber-50 text-amber-900',
        'critical', 'empty' => 'border-red-300 bg-red-50 text-red-900',
        default => 'border-slate-200 bg-slate-100 text-slate-700',
    };

    $dotClass = match ($displayStatus) {
        'normal' => 'bg-emerald-500',
        'low' => 'bg-amber-500',
        'critical', 'empty' => 'bg-red-600',
        default => 'bg-slate-400',
    };
@endphp

@if($variant === 'compact')
    <div
        {{ $attributes->merge(['class' => 'flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 shadow-2xs']) }}
        data-tank-gauge
        data-tank-id="{{ $gauge['tank_id'] ?? 'unconfigured' }}"
        data-tank-level="{{ $level }}"
        data-tank-reserve-pct="{{ $reservePct }}"
        data-tank-reorder-pct="{{ $reorderPct }}"
        data-tank-status="{{ $displayStatus }}"
        role="region"
        aria-label="Estado del tanque: {{ $statusLabel }}, {{ number_format($level, 1) }} por ciento"
    >
        <div class="relative h-12 w-12 shrink-0 overflow-hidden rounded-2xl border-2 border-slate-500 bg-gradient-to-b from-slate-200 to-slate-300 shadow-inner" aria-hidden="true">
            <div data-tank-liquid class="tank-liquid {{ $liquidClass }}"></div>
            <div class="absolute inset-0 z-10 grid place-items-center">
                <span class="rounded bg-slate-950/75 px-1 py-0.5 text-[10px] font-black text-white">{{ round($level) }}%</span>
            </div>
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-extrabold {{ $badgeClass }}">
                    @if($displayStatus === 'normal')
                        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.333a1 1 0 0 1-1.42 0l-3.75-3.792a1 1 0 1 1 1.422-1.406l3.039 3.073 6.539-6.615a1 1 0 0 1 1.414-.007Z" clip-rule="evenodd"/></svg>
                    @elseif($displayStatus === 'low')
                        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 6Zm0 8a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                    @elseif(in_array($displayStatus, ['critical', 'empty'], true))
                        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                    @else
                        <span class="h-1.5 w-1.5 rounded-full {{ $dotClass }}" aria-hidden="true"></span>
                    @endif
                    <span>{{ $statusLabel }}</span>
                </span>
                @if($isConfigured)
                    <span class="text-xs font-black text-slate-900">{{ number_format($saleable, 2) }} gal vendibles</span>
                @endif
            </div>
            <p class="mt-0.5 truncate text-[11px] text-slate-500">
                @if($isConfigured)
                    Actual: <strong class="text-slate-700">{{ number_format($current, 2) }}</strong> / {{ number_format($capacity, 0) }} gal · Res: {{ number_format($reserve, 0) }}
                @else
                    Configure el tanque en Inventario para operar.
                @endif
            </p>
        </div>
    </div>
@else
    <section
        {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6']) }}
        data-tank-gauge
        data-tank-id="{{ $gauge['tank_id'] ?? 'unconfigured' }}"
        data-tank-level="{{ $level }}"
        data-tank-reserve-pct="{{ $reservePct }}"
        data-tank-reorder-pct="{{ $reorderPct }}"
        data-tank-status="{{ $displayStatus }}"
        aria-label="Nivel del tanque principal: {{ $statusLabel }}, {{ number_format($level, 1) }} por ciento"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-lg font-black text-slate-900">{{ $gauge['tank_name'] ?? 'Tanque principal' }}</h2>
                <p class="mt-0.5 text-sm text-slate-500">
                    @if($isConfigured)
                        {{ $gauge['tank_code'] }} · Capacidad operativa {{ number_format($capacity, 0) }} gal
                    @else
                        Sin tanque configurado para esta estación
                    @endif
                </p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-extrabold {{ $badgeClass }}">
                @if($displayStatus === 'normal')
                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.333a1 1 0 0 1-1.42 0l-3.75-3.792a1 1 0 1 1 1.422-1.406l3.039 3.073 6.539-6.615a1 1 0 0 1 1.414-.007Z" clip-rule="evenodd"/></svg>
                @elseif($displayStatus === 'low')
                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 6Zm0 8a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                @elseif(in_array($displayStatus, ['critical', 'empty'], true))
                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                @else
                    <span class="h-2 w-2 rounded-full {{ $dotClass }}" aria-hidden="true"></span>
                @endif
                <span>{{ $statusLabel }}</span>
            </span>
        </div>

        <div class="relative mx-auto mt-7 max-w-2xl px-2 pb-8 sm:px-6">
            {{-- Soportes metálicos inferiores del tanque --}}
            <div class="absolute bottom-0 left-[22%] h-8 w-10 rounded-b-lg bg-gradient-to-b from-slate-600 to-slate-700 shadow-sm sm:w-12" aria-hidden="true"></div>
            <div class="absolute bottom-0 right-[22%] h-8 w-10 rounded-b-lg bg-gradient-to-b from-slate-600 to-slate-700 shadow-sm sm:w-12" aria-hidden="true"></div>

            {{-- Cilindro 3D CSS puro --}}
            <div class="tank-cylinder h-52 sm:h-56">
                <div data-tank-liquid class="tank-liquid {{ $liquidClass }}" aria-hidden="true"></div>

                @if($isConfigured && $reorderPct > 0 && $reorderPct < 100)
                    <div
                        data-tank-reorder-line
                        class="pointer-events-none absolute inset-x-0 z-[2] border-t-2 border-dashed border-amber-500/90"
                        aria-hidden="true"
                    >
                        <span class="absolute right-8 -top-5 rounded bg-amber-950/85 px-1.5 py-0.5 text-[10px] font-bold text-amber-200 shadow-xs sm:right-12">
                            Pedido {{ number_format($reorder, 0) }} gal
                        </span>
                    </div>
                @endif

                @if($isConfigured && $reservePct > 0 && $reservePct < 100)
                    <div
                        data-tank-reserve-line
                        class="pointer-events-none absolute inset-x-0 z-[2] border-t-2 border-dashed border-red-500/95"
                        aria-hidden="true"
                    >
                        <span class="absolute left-10 -top-5 rounded bg-red-950/90 px-1.5 py-0.5 text-[10px] font-bold text-red-100 shadow-xs sm:left-14">
                            Reserva {{ number_format($reserve, 0) }} gal
                        </span>
                    </div>
                @endif

                {{-- Placa de lectura de alto contraste ubicada en zona superior-media para no tapar marcas de umbral --}}
                <div class="absolute inset-0 z-10 flex items-start justify-center px-4 pt-3.5 sm:pt-4">
                    <div class="rounded-2xl border border-white/15 bg-slate-950/78 px-4 py-2.5 text-center text-white shadow-lg backdrop-blur-[2px]">
                        @if($isConfigured)
                            <p class="text-2xl font-black leading-none tracking-tight sm:text-3xl">{{ number_format($level, 1) }}%</p>
                            <p class="mt-1 text-sm font-extrabold text-slate-100 sm:text-base">{{ number_format($current, 2) }} gal</p>
                            <p class="mt-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-300">
                                {{ number_format($saleable, 2) }} gal disponibles para vender
                            </p>
                        @else
                            <p class="text-lg font-black">Sin configurar</p>
                            <p class="mt-1 text-xs text-slate-300">Registre capacidad y reserva del tanque</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <dl class="mt-2 grid gap-2.5 sm:grid-cols-3 text-xs">
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                <dt class="font-bold uppercase tracking-wider text-slate-500">Inventario teórico</dt>
                <dd class="mt-1 text-sm font-black text-slate-900">{{ $isConfigured ? number_format($current, 2).' / '.number_format($capacity, 0).' gal' : 'Sin configurar' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                <dt class="font-bold uppercase tracking-wider text-slate-500">Umbrales (Pedido / Reserva)</dt>
                <dd class="mt-1 text-sm font-black text-slate-900">{{ $isConfigured ? number_format($reorder, 0).' / '.number_format($reserve, 0).' gal' : '—' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                <dt class="font-bold uppercase tracking-wider text-slate-500">Última lectura física</dt>
                @if($physical !== null)
                    <dd class="mt-1 text-sm font-black text-slate-900">{{ number_format($physical, 2) }} gal</dd>
                    <p class="mt-0.5 text-[11px] text-slate-500">{{ $physicalAt }}@if($difference !== null) · Dif: <strong class="{{ $difference < 0 ? 'text-red-700' : 'text-slate-700' }}">{{ number_format($difference, 2) }}</strong>@endif</p>
                @else
                    <dd class="mt-1 text-sm font-bold text-slate-600">Sin lectura física</dd>
                    <p class="mt-0.5 text-[11px] text-slate-500">Registre inspección manual</p>
                @endif
            </div>
        </dl>

        @if($ctaUrl && $ctaLabel)
            <div class="mt-4 text-center">
                <a class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-50 px-4 py-2.5 text-sm font-bold text-blue-700 transition hover:bg-blue-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" href="{{ $ctaUrl }}">{{ $ctaLabel }}</a>
            </div>
        @endif
    </section>
@endif
