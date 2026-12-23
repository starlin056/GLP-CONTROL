@props([
    'eyebrow' => null,
    'title',
    'description' => null,
    'eyebrowClass' => 'text-blue-600',
    'headingLevel' => 'h1',
])

@php($tag = in_array($headingLevel, ['h1', 'h2'], true) ? $headingLevel : 'h1')

<div {{ $attributes->merge(['class' => 'mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end']) }}>
    <div class="min-w-0">
        @if($eyebrow)
            <p class="text-xs font-bold uppercase tracking-widest {{ $eyebrowClass }}">{{ $eyebrow }}</p>
        @endif
        <{{ $tag }} class="mt-1 text-2xl font-black tracking-tight text-slate-900 sm:text-3xl">{{ $title }}</{{ $tag }}>
        @if($description)
            <p class="mt-1.5 max-w-3xl text-sm leading-relaxed text-slate-600">{{ $description }}</p>
        @endif
        @isset($meta)
            <div class="mt-3 flex flex-wrap items-center gap-2">
                {{ $meta }}
            </div>
        @endisset
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
