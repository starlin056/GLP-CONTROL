@props(['name', 'class' => 'h-5 w-5'])
<svg {{ $attributes->merge(['class' => $class, 'aria-hidden' => 'true', 'fill' => 'none', 'viewBox' => '0 0 24 24', 'stroke' => 'currentColor', 'stroke-width' => '1.8']) }}>
@switch($name)
    @case('dashboard') <path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4h5A1.5 1.5 0 0 1 12 5.5v5a1.5 1.5 0 0 1-1.5 1.5h-5A1.5 1.5 0 0 1 4 10.5v-5ZM12 13.5a1.5 1.5 0 0 1 1.5-1.5h5a1.5 1.5 0 0 1 1.5 1.5v5a1.5 1.5 0 0 1-1.5 1.5h-5a1.5 1.5 0 0 1-1.5-1.5v-5ZM4 18.5A1.5 1.5 0 0 1 5.5 17h5a1.5 1.5 0 0 1 1.5 1.5v.5H4v-.5Z"/> @break
    @case('sales') <path stroke-linecap="round" stroke-linejoin="round" d="M5 4h14l-1 16H6L5 4Zm3 4h8M9 12h6M9 16h3M8 4V2m8 2V2"/> @break
    @case('tank') <path stroke-linecap="round" stroke-linejoin="round" d="M5 7a7 7 0 0 1 14 0v10a7 7 0 0 1-14 0V7Zm0 4h14M8 15h8"/> @break
    @case('dispenser') <path stroke-linecap="round" stroke-linejoin="round" d="M6 20V5a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v15M4 20h16M9 7h5m-5 4h5m4-2h1.5A1.5 1.5 0 0 1 21 10.5V15M17 15h4"/> @break
    @case('gauge') <path stroke-linecap="round" stroke-linejoin="round" d="M4 15a8 8 0 1 1 16 0M6 15h12M12 15l3-4M7 19h10"/> @break
    @case('purchase') <path stroke-linecap="round" stroke-linejoin="round" d="M4 5h16v14H4V5Zm4-3h8v3H8V2Zm0 8h8m-8 4h5"/> @break
    @case('supplier') <path stroke-linecap="round" stroke-linejoin="round" d="M4 20V6l8-4 8 4v14M4 10h16M8 20v-5h8v5"/> @break
    @case('cash') <path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18v12H3V7Zm3 4h.01M18 15h.01M8 3h8v4H8V3Zm2 10h4"/> @break
    @case('invoice-control') <path stroke-linecap="round" stroke-linejoin="round" d="M6 3h9l3 3v15H6V3Zm9 0v4h4M9 11h6m-6 4h4m4 0 1.5 1.5L21 14"/> @break
    @case('report') <path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h16M8 16v-5m4 5V7m4 9v-8"/> @break
    @case('maintenance') <path stroke-linecap="round" stroke-linejoin="round" d="m14.5 6.5 3-3 3 3-3 3m-1.5-1.5L9 15m-5 5 5-1 1-4-3-3-4 1-1 4 3 3Z"/> @break
    @case('profile') <path stroke-linecap="round" stroke-linejoin="round" d="M16 20v-1.5A3.5 3.5 0 0 0 12.5 15h-5A3.5 3.5 0 0 0 4 18.5V20m6-9a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm5-5h5m-2.5-2.5V8.5"/> @break
    @case('logout') <path stroke-linecap="round" stroke-linejoin="round" d="M14 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-3m-3-4h9m0 0-3-3m3 3-3 3"/> @break
    @case('audit') <path stroke-linecap="round" stroke-linejoin="round" d="M9 5h6m-7 4h8m-8 4h5m-7 7h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-1V3H7v1H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Zm7-3 1.5 1.5L18 15"/> @break
    @case('company') <path stroke-linecap="round" stroke-linejoin="round" d="M4 20V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v15M4 20h16M8 7h2m4 0h2M8 11h2m4 0h2M8 15h2m4 0h2"/> @break
    @case('notification') <path stroke-linecap="round" stroke-linejoin="round" d="M15 18H5.5A1.5 1.5 0 0 1 4 16.5v-.8c0-.45.2-.87.55-1.15l1.2-.96V10a6.25 6.25 0 0 1 12.5 0v3.59l1.2.96c.35.28.55.7.55 1.15v.8a1.5 1.5 0 0 1-1.5 1.5H15m0 0a3 3 0 0 1-6 0"/> @break
    @case('manual') <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/> @break
    @case('license') <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5.586a1 1 0 0 1 .707.293l5.414 5.414a1 1 0 0 1 .293.707V19a2 2 0 0 1-2 2Z"/> @break
    @case('search') <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Z"/> @break
    @case('download') <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/> @break
@endswitch
</svg>
