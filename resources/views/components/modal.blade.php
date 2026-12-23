@props([
    'id',
    'titleId' => null,
    'eyebrow' => null,
    'title',
    'description' => null,
    'maxWidth' => 'max-w-2xl',
    'headerClass' => 'border-b border-slate-100 bg-white text-slate-900',
    'closeButtonClass' => 'text-slate-500 hover:bg-slate-100 hover:text-slate-800',
])

@php($resolvedTitleId = $titleId ?: $id.'-title')

<div
    id="{{ $id }}"
    data-modal-dialog
    data-modal-display="flex"
    class="fixed inset-0 z-50 hidden items-end justify-center bg-slate-950/65 p-2 backdrop-blur-xs sm:items-center sm:p-4"
    role="dialog"
    aria-modal="true"
    aria-hidden="true"
    aria-labelledby="{{ $resolvedTitleId }}"
>
    <div class="flex max-h-[92dvh] w-full {{ $maxWidth }} flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl sm:rounded-3xl">
        <div class="flex shrink-0 items-start justify-between gap-4 px-5 py-4 sm:px-6 sm:py-5 {{ $headerClass }}">
            <div class="min-w-0">
                @if($eyebrow)
                    <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-blue-600">{{ $eyebrow }}</p>
                @endif
                <h2 id="{{ $resolvedTitleId }}" class="mt-0.5 text-lg font-black leading-tight sm:text-xl">{{ $title }}</h2>
                @if($description)
                    <p class="mt-1 text-xs opacity-80">{{ $description }}</p>
                @endif
            </div>
            <button
                type="button"
                data-modal-close
                class="grid h-10 w-10 shrink-0 place-items-center rounded-xl transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 {{ $closeButtonClass }}"
                aria-label="Cerrar ventana"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
            {{ $slot }}
        </div>
    </div>
</div>
