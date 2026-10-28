@php($announceSystemUpdates = session()->pull('announce_system_updates', false))
@php($autoOpen = $autoOpen ?? auth()->check())
<div id="system-updates-modal" data-announce-updates="{{ $announceSystemUpdates ? '1' : '0' }}" data-auto-open="{{ $autoOpen ? '1' : '0' }}" class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm transition-opacity" role="dialog" aria-modal="true" aria-labelledby="system-updates-title">
    <div class="relative w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden rounded-3xl bg-white shadow-2xl border border-slate-100">
        <div class="relative bg-gradient-to-r from-slate-900 via-indigo-950 to-blue-900 p-6 text-white shrink-0">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 px-2.5 py-0.5 text-[10px] font-black uppercase tracking-wider text-emerald-300 border border-emerald-400/30">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                            GLP Control
                        </span>
                        <span id="system-updates-version" class="rounded-full bg-white/10 px-2.5 py-0.5 text-xs font-bold text-white border border-white/20">
                            v{{ config('app.version') }}
                        </span>
                    </div>
                    <h2 id="system-updates-title" class="mt-2.5 text-xl sm:text-2xl font-black text-white tracking-tight">
                        Novedades y Actualizaciones del Sistema
                    </h2>
                    <p id="system-updates-subtitle" class="mt-1 text-xs text-blue-200">
                        Prioridad: Facturación Electrónica DGII y Buscador Global.
                    </p>
                </div>
                <button id="system-updates-x-close" type="button" class="grid h-9 w-9 place-items-center rounded-xl bg-white/10 text-white/80 hover:bg-white/20 hover:text-white transition cursor-pointer" aria-label="Cerrar ventana">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-4">
            <div id="system-updates-items" class="space-y-3.5"></div>
            <div id="system-updates-notice" class="rounded-2xl border border-amber-200 bg-gradient-to-r from-amber-50 to-orange-50 p-4 text-xs sm:text-sm leading-relaxed text-amber-900 font-medium shadow-xs"></div>
        </div>

        <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50/80 px-6 py-4 shrink-0">
            <span class="text-[11px] text-slate-500 font-medium">
                Actualizado para su estación · {{ config('app.timezone') }}
            </span>
            <button id="system-updates-close" type="button" class="rounded-xl bg-slate-900 px-6 py-2.5 text-xs sm:text-sm font-bold text-white shadow-xs transition hover:bg-slate-800 cursor-pointer">
                Entendido y Continuar
            </button>
        </div>
    </div>
</div>
<script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        const modal = document.getElementById('system-updates-modal');
        const closeBtn = document.getElementById('system-updates-close');
        const xCloseBtn = document.getElementById('system-updates-x-close');
        if (!modal) return;
        const storageKey = 'glp-control-system-updates-revision';
        const announceOnLogin = modal.dataset.announceUpdates === '1';
        let cachedUpdates = null;

        const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (c) => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', "'":'&#039;', '"':'&quot;' }[c]));

        const getTagClass = (color) => {
            const map = {
                emerald: 'bg-emerald-100 text-emerald-800 border-emerald-200',
                blue: 'bg-blue-100 text-blue-800 border-blue-200',
                purple: 'bg-purple-100 text-purple-800 border-purple-200',
                amber: 'bg-amber-100 text-amber-800 border-amber-200',
                teal: 'bg-teal-100 text-teal-800 border-teal-200',
                indigo: 'bg-indigo-100 text-indigo-800 border-indigo-200'
            };
            return map[color] || 'bg-slate-100 text-slate-700 border-slate-200';
        };

        const getStatusBadge = (status, label) => {
            if (status === 'completed') {
                return `<span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-emerald-800 border border-emerald-300">
                    <svg class="h-3 w-3 text-emerald-600 shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                    ${escapeHtml(label || 'Completada')}
                </span>`;
            }
            if (status === 'in_progress') {
                return `<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-amber-800 border border-amber-300">
                    <span class="h-1.5 w-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                    ${escapeHtml(label || 'En Desarrollo')}
                </span>`;
            }
            return `<span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-slate-600 border border-slate-300">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                ${escapeHtml(label || 'Próximamente')}
            </span>`;
        };

        const renderModal = (updates) => {
            if (!updates) return;
            cachedUpdates = updates;
            const versionEl = document.getElementById('system-updates-version');
            const titleEl = document.getElementById('system-updates-title');
            const subtitleEl = document.getElementById('system-updates-subtitle');
            const itemsEl = document.getElementById('system-updates-items');
            const noticeEl = document.getElementById('system-updates-notice');

            if (versionEl) versionEl.textContent = `v${escapeHtml(updates.version)}`;
            if (titleEl && updates.title) titleEl.textContent = updates.title;
            if (subtitleEl && updates.subtitle) subtitleEl.textContent = updates.subtitle;
            if (noticeEl) noticeEl.textContent = updates.notice || '';

            if (itemsEl) {
                itemsEl.innerHTML = (updates.items || []).map((item) => {
                    const tag = item.tag ? `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black border ${getTagClass(item.tag_color)}">${escapeHtml(item.tag)}</span>` : '';
                    const statusBadge = item.status ? getStatusBadge(item.status, item.status_label) : '';
                    const priority = item.priority ? `<span class="inline-flex items-center rounded-full bg-indigo-600 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-white">Prioridad</span>` : '';
                    const articleClass = item.priority
                        ? 'rounded-2xl border border-indigo-300 bg-indigo-50/70 p-4 shadow-xs'
                        : 'rounded-2xl border border-slate-200 bg-white p-3.5';
                    return `
                        <article class="${articleClass}">
                            <div class="flex flex-wrap items-center gap-2 mb-2">
                                ${priority}
                                ${statusBadge}
                                ${tag}
                            </div>
                            <h3 class="font-bold text-slate-900 ${item.priority ? 'text-sm sm:text-base' : 'text-sm'} leading-snug mb-1">${escapeHtml(item.title)}</h3>
                            <p class="text-xs leading-relaxed text-slate-600">${escapeHtml(item.message)}</p>
                        </article>
                    `;
                }).join('');
            }
        };

        const showModal = () => {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        const hideModal = () => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            const stamp = cachedUpdates?.revision || cachedUpdates?.version;
            if (stamp) localStorage.setItem(storageKey, stamp);
        };

        if (closeBtn) closeBtn.addEventListener('click', hideModal);
        if (xCloseBtn) xCloseBtn.addEventListener('click', hideModal);

        modal.addEventListener('click', (e) => {
            if (e.target === modal) hideModal();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                hideModal();
            }
        });

        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('.open-system-updates-btn');
            if (trigger) {
                e.preventDefault();
                if (cachedUpdates) {
                    showModal();
                } else {
                    fetch('{{ route('system-updates') }}', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                        .then((r) => r.ok ? r.json() : null)
                        .then((data) => {
                            if (data) {
                                renderModal(data);
                                showModal();
                            }
                        });
                }
            }
        });

        fetch('{{ route('system-updates') }}', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((response) => response.ok ? response.json() : null)
            .then((updates) => {
                if (!updates) return;
                renderModal(updates);
                const stamp = updates.revision || updates.version;
                if (announceOnLogin || (modal.dataset.autoOpen === '1' && localStorage.getItem(storageKey) !== stamp)) {
                    showModal();
                }
            })
            .catch(() => {});
    })();
</script>
