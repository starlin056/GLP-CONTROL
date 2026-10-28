@extends(auth()->user()?->is_master ? 'layouts.master' : 'layouts.app')

@section('title', 'Manual de usuario · GLP Control')
@section('heading', 'Manual de usuario')

@section('content')
<style nonce="{{ $cspNonce ?? '' }}">
    .manual-step-text b, .manual-step-text strong {
        color: #0f172a;
        font-weight: 700;
    }
    .manual-step-text i, .manual-step-text em {
        color: #475569;
        font-style: italic;
    }
</style>

<div class="space-y-7">
    {{-- Encabezado estándar del sistema (100% Light Mode acorde al diseño de GLP Control) --}}
    <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Guías operativas oficiales</p>
            <h1 class="mt-1 text-3xl font-black text-slate-900">Manual de Usuario Interactivo</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-500">
                Aprenda a operar cada función del sistema con instrucciones paso a paso adaptadas a su rol. Todo lo necesario para despachar, cuadrar caja, gestionar inventario y facturar con comprobantes fiscales.
            </p>
        </div>

        {{-- Buscador integrado en el diseño del sistema --}}
        <div class="relative w-full max-w-md">
            <label for="manual-search-input" class="sr-only">Buscar en el manual</label>
            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <path d="m21 21-4.35-4.35"></path>
                </svg>
            </div>
            <input 
                id="manual-search-input" 
                type="search" 
                placeholder="Buscar función (ej. abrir turno, venta, anular...)" 
                class="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-10 pr-9 text-sm font-medium text-slate-800 placeholder-slate-400 shadow-xs transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                autocomplete="off"
            >
            <button id="manual-search-clear" type="button" class="absolute inset-y-0 right-0 hidden items-center pr-3 text-slate-400 hover:text-slate-700" aria-label="Limpiar búsqueda">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                </svg>
            </button>
        </div>
    </div>

    {{-- Filtro de pestañas por módulo en estilo de botones nativo --}}
    <nav class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-thin" aria-label="Categorías del manual">
        <button type="button" data-module-filter="all" class="manual-tab-btn flex-none rounded-xl border border-blue-600 bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-xs transition">
            Todos los módulos ({{ count($modules) }})
        </button>
        @foreach($modules as $module)
            <button type="button" data-module-filter="{{ $module['id'] }}" class="manual-tab-btn flex-none rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:border-slate-400 hover:bg-slate-50">
                <span>{{ $module['name'] }}</span>
            </button>
        @endforeach
    </nav>

    {{-- Estado cuando no hay resultados de búsqueda --}}
    <div id="manual-no-results" class="hidden rounded-3xl border border-slate-200 bg-white p-12 text-center shadow-sm">
        <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl border border-amber-200 bg-amber-50 text-amber-600">
            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="8"></circle>
                <path d="m21 21-4.35-4.35"></path>
                <path d="M8 11h6"></path>
            </svg>
        </div>
        <h3 class="mt-4 text-lg font-bold text-slate-900">No encontramos coincidencias</h3>
        <p class="mt-1 text-sm text-slate-500">Pruebe con otros términos como <b>apertura</b>, <b>anulación</b>, <b>factura</b> o <b>despacho</b>.</p>
        <button id="manual-reset-search" type="button" class="mt-5 rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-blue-700 shadow-xs transition">
            Ver todas las guías
        </button>
    </div>

    {{-- Lista de módulos y guías en tarjetas blancas limpias --}}
    <div id="manual-modules-container" class="space-y-7">
        @foreach($modules as $module)
            <article data-module-card="{{ $module['id'] }}" class="manual-module-card overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm transition hover:border-slate-300">
                {{-- Encabezado del Módulo --}}
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-100 bg-slate-50/70 p-5 sm:p-6">
                    <div class="flex items-start gap-4">
                        <div class="grid h-11 w-11 flex-none place-items-center rounded-2xl border border-blue-100 bg-blue-50 text-blue-600">
                            <x-icon :name="$module['icon']" class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-xl font-bold text-slate-900">{{ $module['name'] }}</h2>
                                <span class="rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-bold text-blue-700">
                                    {{ $module['badge'] }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">{{ $module['description'] }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 self-start sm:self-auto">
                        <span class="text-xs font-semibold text-slate-400 mr-1 uppercase tracking-wider">Roles:</span>
                        @foreach($module['roles'] as $role)
                            <span class="rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-xs font-medium text-slate-600">
                                {{ $role }}
                            </span>
                        @endforeach
                    </div>
                </div>

                {{-- Guías paso a paso del Módulo --}}
                <div class="divide-y divide-slate-100 p-5 sm:p-6">
                    @foreach($module['guides'] as $guideIndex => $guide)
                        <div class="manual-guide-item py-5 first:pt-0 last:pb-0">
                            <button type="button" class="manual-accordion-btn group flex w-full items-start justify-between gap-4 text-left focus-visible:outline-none" aria-expanded="true">
                                <div class="flex items-center gap-3">
                                    <span class="grid h-7 w-7 flex-none place-items-center rounded-full bg-slate-100 text-xs font-bold text-slate-700 transition group-hover:bg-blue-50 group-hover:text-blue-700">
                                        {{ $loop->iteration }}
                                    </span>
                                    <h3 class="text-base font-bold text-slate-900 transition group-hover:text-blue-600">
                                        {{ $guide['title'] }}
                                    </h3>
                                </div>
                                <svg class="manual-chevron h-5 w-5 flex-none text-slate-400 transition-transform duration-200 rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>

                            <div class="manual-guide-content mt-4 space-y-3">
                                <ol class="space-y-2.5 pl-0 sm:pl-10">
                                    @foreach($guide['steps'] as $stepIndex => $step)
                                        <li class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/50 p-3.5 text-slate-800 transition hover:bg-white hover:border-slate-300">
                                            <span class="grid h-6 w-6 flex-none place-items-center rounded-lg border border-blue-200 bg-blue-50 text-xs font-bold text-blue-700">
                                                {{ $loop->iteration }}
                                            </span>
                                            <div class="manual-step-text flex-1 text-sm leading-relaxed text-slate-700">
                                                {!! $step !!}
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>

                                @if(!empty($guide['tip']))
                                    <div class="ml-0 sm:ml-10 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                                        <div class="flex items-start gap-3">
                                            <span class="text-lg flex-none leading-none">💡</span>
                                            <div>
                                                <strong class="text-xs font-bold uppercase tracking-wider text-amber-800">Consejo de operación:</strong>
                                                <p class="mt-1 text-sm text-amber-900 leading-relaxed">{{ $guide['tip'] }}</p>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>

    {{-- Preguntas Frecuentes y Asistencia --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-6 sm:p-8 shadow-sm">
        <div class="max-w-2xl">
            <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Resolución de dudas</p>
            <h2 class="mt-1 text-2xl font-black text-slate-900">Preguntas Frecuentes de Operación</h2>
            <p class="mt-2 text-sm text-slate-500">Respuestas directas a las situaciones más habituales en la pista y administración.</p>
        </div>

        <div class="mt-6 space-y-3">
            <details class="group rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition open:bg-white open:border-slate-300">
                <summary class="flex cursor-pointer list-none items-center justify-between text-sm font-bold text-slate-800 hover:text-blue-600">
                    <span>¿Qué hacer si el cuadre de caja registra una diferencia o faltante?</span>
                    <span class="ml-4 flex-none text-slate-400 font-bold transition group-open:rotate-180">⌄</span>
                </summary>
                <div class="mt-3 border-t border-slate-100 pt-3 text-sm leading-relaxed text-slate-600">
                    Revise primero que todos los comprobantes de transferencias y vouchers de tarjeta estén debidamente ingresados con sus referencias. Si la diferencia persiste, detalle la causa en el campo de observaciones antes de enviar a cierre. El supervisor validará la discrepancia para su conciliación final.
                </div>
            </details>

            <details class="group rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition open:bg-white open:border-slate-300">
                <summary class="flex cursor-pointer list-none items-center justify-between text-sm font-bold text-slate-800 hover:text-blue-600">
                    <span>¿Por qué no puedo reducir la lectura de un totalizador?</span>
                    <span class="ml-4 flex-none text-slate-400 font-bold transition group-open:rotate-180">⌄</span>
                </summary>
                <div class="mt-3 border-t border-slate-100 pt-3 text-sm leading-relaxed text-slate-600">
                    Los totalizadores mecánicos y electrónicos de las dispensadoras de GLP son acumulativos por diseño técnico y normativa fiscal. El sistema bloquea reducciones de totalizador para prevenir manipulaciones y pérdidas no registradas de combustible.
                </div>
            </details>

            <details class="group rounded-2xl border border-slate-200 bg-slate-50/60 p-4 transition open:bg-white open:border-slate-300">
                <summary class="flex cursor-pointer list-none items-center justify-between text-sm font-bold text-slate-800 hover:text-blue-600">
                    <span>¿Cómo se renueva la licencia de GLP Control antes de su vencimiento?</span>
                    <span class="ml-4 flex-none text-slate-400 font-bold transition group-open:rotate-180">⌄</span>
                </summary>
                <div class="mt-3 border-t border-slate-100 pt-3 text-sm leading-relaxed text-slate-600">
                    Haga clic en el indicador de licencia en la barra superior (que muestra <b>Renueva en Xd Xh</b>) y seleccione <b>Renovar o Ampliar Licencia</b>, o diríjase a la sección de planes en la pantalla principal para registrar su orden de renovación mediante transferencia bancaria.
                </div>
            </details>
        </div>
    </section>
</div>

{{-- Script de interactividad y búsqueda en vivo sin inline JS (compatible con CSP) --}}
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const searchInput = document.getElementById('manual-search-input');
    const searchClear = document.getElementById('manual-search-clear');
    const tabButtons = document.querySelectorAll('.manual-tab-btn');
    const moduleCards = document.querySelectorAll('.manual-module-card');
    const noResults = document.getElementById('manual-no-results');
    const resetSearchBtn = document.getElementById('manual-reset-search');
    const accordionButtons = document.querySelectorAll('.manual-accordion-btn');

    let activeFilter = 'all';

    // Manejo de acordeones para las guías
    accordionButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const content = btn.nextElementSibling;
            const chevron = btn.querySelector('.manual-chevron');
            const isExpanded = btn.getAttribute('aria-expanded') === 'true';

            btn.setAttribute('aria-expanded', String(!isExpanded));
            if (content) {
                content.classList.toggle('hidden', isExpanded);
            }
            if (chevron) {
                chevron.classList.toggle('rotate-180', !isExpanded);
            }
        });
    });

    // Función de filtrado por búsqueda y pestaña
    const applyFilters = () => {
        const query = (searchInput?.value || '').trim().toLowerCase();
        let visibleModuleCount = 0;

        if (searchClear) {
            searchClear.classList.toggle('hidden', query === '');
            searchClear.classList.toggle('flex', query !== '');
        }

        moduleCards.forEach((card) => {
            const moduleId = card.getAttribute('data-module-card');
            const cardText = card.textContent.toLowerCase();

            const matchesCategory = (activeFilter === 'all' || moduleId === activeFilter);
            const matchesQuery = query === '' || cardText.includes(query);

            if (matchesCategory && matchesQuery) {
                card.classList.remove('hidden');
                visibleModuleCount++;

                // Si hay búsqueda activa, expandir todas las guías coincidentes
                if (query !== '') {
                    card.querySelectorAll('.manual-guide-item').forEach((item) => {
                        const itemText = item.textContent.toLowerCase();
                        const accordionBtn = item.querySelector('.manual-accordion-btn');
                        const content = item.querySelector('.manual-guide-content');
                        const chevron = item.querySelector('.manual-chevron');

                        if (itemText.includes(query)) {
                            item.classList.remove('hidden');
                            accordionBtn?.setAttribute('aria-expanded', 'true');
                            content?.classList.remove('hidden');
                            chevron?.classList.add('rotate-180');
                        } else {
                            item.classList.add('hidden');
                        }
                    });
                } else {
                    // Restaurar visibilidad de las guías
                    card.querySelectorAll('.manual-guide-item').forEach((item) => {
                        item.classList.remove('hidden');
                    });
                }
            } else {
                card.classList.add('hidden');
            }
        });

        if (noResults) {
            noResults.classList.toggle('hidden', visibleModuleCount > 0);
        }
    };

    // Eventos de pestañas
    tabButtons.forEach((tab) => {
        tab.addEventListener('click', () => {
            activeFilter = tab.getAttribute('data-module-filter') || 'all';

            tabButtons.forEach((btn) => {
                const isActive = btn === tab;
                btn.classList.toggle('bg-blue-600', isActive);
                btn.classList.toggle('text-white', isActive);
                btn.classList.toggle('border-blue-600', isActive);
                btn.classList.toggle('font-bold', isActive);
                btn.classList.toggle('bg-white', !isActive);
                btn.classList.toggle('text-slate-700', !isActive);
                btn.classList.toggle('border-slate-300', !isActive);
                btn.classList.toggle('font-semibold', !isActive);
            });

            applyFilters();
        });
    });

    // Eventos de búsqueda
    searchInput?.addEventListener('input', applyFilters);

    searchClear?.addEventListener('click', () => {
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
            applyFilters();
        }
    });

    resetSearchBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        activeFilter = 'all';
        tabButtons.forEach((btn, index) => {
            const isFirst = index === 0;
            btn.classList.toggle('bg-blue-600', isFirst);
            btn.classList.toggle('text-white', isFirst);
            btn.classList.toggle('border-blue-600', isFirst);
            btn.classList.toggle('font-bold', isFirst);
            btn.classList.toggle('bg-white', !isFirst);
            btn.classList.toggle('text-slate-700', !isFirst);
            btn.classList.toggle('border-slate-300', !isFirst);
            btn.classList.toggle('font-semibold', !isFirst);
        });
        applyFilters();
    });
})();
</script>
@endsection
