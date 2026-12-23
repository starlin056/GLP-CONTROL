@props([
    'action' => null,
    'resetUrl' => null,
    'activeFilters' => [],
    'ariaLabel' => 'Filtros de búsqueda',
    'submitLabel' => 'Filtrar',
    'resetLabel' => 'Limpiar',
    'summary' => null,
])

@php
    $activeChips = collect($activeFilters)->filter(fn ($chip) => filled($chip['value'] ?? null))->values();
    $hasActiveFilters = $activeChips->isNotEmpty();
@endphp

<section aria-label="{{ $ariaLabel }}" {{ $attributes->merge(['class' => 'mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5']) }}>
    <form method="get" @if($action) action="{{ $action }}" @endif class="flex flex-col gap-4 lg:flex-row lg:items-end">
        <div class="grid flex-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {{ $slot }}
        </div>

        <div class="flex flex-wrap items-center gap-2 lg:shrink-0">
            <button type="submit" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 sm:flex-none">
                {{ $submitLabel }}
            </button>
            @if($resetUrl && $hasActiveFilters)
                <a href="{{ $resetUrl }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-center text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
                    {{ $resetLabel }}
                </a>
            @endif
        </div>
    </form>

    @if($hasActiveFilters || $summary)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
            <div class="flex flex-wrap items-center gap-2">
                @if($hasActiveFilters)
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Filtros activos:</span>
                    @foreach($activeChips as $chip)
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">
                            <span class="text-blue-600">{{ $chip['label'] }}:</span>
                            <span>{{ $chip['value'] }}</span>
                        </span>
                    @endforeach
                @endif
            </div>
            @if($summary)
                <p class="text-xs font-semibold text-slate-500">{{ $summary }}</p>
            @endif
        </div>
    @endif
</section>
