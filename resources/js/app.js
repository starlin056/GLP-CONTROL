import './bootstrap';

const initExportModules = () => {
    if (document.querySelector('form[data-fiscal-backup-form]')) {
        import('./fiscal-backup').then(({ initFiscalBackupForms }) => initFiscalBackupForms());
    }
    if (document.querySelector('[data-invoice-export-page]')) {
        import('./invoice-exports').then(({ initInvoiceExports }) => initInvoiceExports());
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initExportModules);
} else {
    initExportModules();
}

const FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'summary',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

const getFocusableElements = (container) => {
    if (!container) return [];
    return [...container.querySelectorAll(FOCUSABLE_SELECTOR)].filter((el) => {
        if (el.closest('[hidden], .hidden, [inert]')) return false;
        return el.offsetParent !== null || el === document.activeElement;
    });
};

const trapFocusInContainer = (event, container) => {
    if (event.key !== 'Tab' || !container) return;
    const focusables = getFocusableElements(container);
    if (focusables.length === 0) {
        event.preventDefault();
        return;
    }
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey) {
        if (document.activeElement === first || !container.contains(document.activeElement)) {
            event.preventDefault();
            last.focus({ preventScroll: true });
        }
    } else if (document.activeElement === last || !container.contains(document.activeElement)) {
        event.preventDefault();
        first.focus({ preventScroll: true });
    }
};

const appShell = document.querySelector('[data-app-shell]');
const openModals = [];

const syncShellInert = () => {
    if (!appShell) return;
    const shouldInert = (sidebarOpen && isMobileSidebar()) || openModals.length > 0;
    if (shouldInert) {
        appShell.setAttribute('inert', '');
    } else {
        appShell.removeAttribute('inert');
    }
};

const openAccessibleModal = (modal, trigger = null) => {
    if (!modal) return;
    modal._lastTrigger = trigger || document.activeElement;
    modal.classList.remove('hidden');
    if (modal.dataset.modalDisplay === 'flex') {
        modal.classList.add('flex');
    }
    modal.setAttribute('aria-hidden', 'false');
    if (!openModals.includes(modal)) {
        openModals.push(modal);
    }
    document.body.classList.add('modal-open');
    syncShellInert();
    const target = modal.querySelector('[data-modal-initial-focus]')
        || modal.querySelector('[data-modal-close]')
        || getFocusableElements(modal)[0];
    window.setTimeout(() => target?.focus?.({ preventScroll: true }), 0);
};

const closeAccessibleModal = (modal, { restoreFocus = true } = {}) => {
    if (!modal) return;
    modal.classList.add('hidden');
    if (modal.dataset.modalDisplay === 'flex') {
        modal.classList.remove('flex');
    }
    modal.setAttribute('aria-hidden', 'true');
    const idx = openModals.indexOf(modal);
    if (idx >= 0) openModals.splice(idx, 1);
    if (openModals.length === 0) {
        document.body.classList.remove('modal-open');
    }
    syncShellInert();
    if (restoreFocus && modal._lastTrigger?.focus) {
        modal._lastTrigger.focus({ preventScroll: true });
    }
    modal._lastTrigger = null;
};

window.GlpModal = {
    open: openAccessibleModal,
    close: closeAccessibleModal,
};

document.querySelectorAll('[data-modal-dialog]').forEach((modal) => {
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeAccessibleModal(modal);
        }
    });
    modal.querySelectorAll('[data-modal-close]').forEach((button) => {
        button.addEventListener('click', () => closeAccessibleModal(modal));
    });
});

document.querySelectorAll('[data-print-page]').forEach((button) => button.addEventListener('click', () => {
    button.setAttribute('aria-busy', 'true');
    window.print();
    window.setTimeout(() => button.removeAttribute('aria-busy'), 500);
}));
document.querySelectorAll('[data-history-back]').forEach((button) => button.addEventListener('click', () => history.back()));

document.querySelectorAll('[data-cash-close-form]').forEach((form) => {
    const submit = form.querySelector('[data-cash-close-submit]');
    if (!submit) return;

    const updateSubmitState = () => {
        const requiredFields = [...form.querySelectorAll('input[required], textarea[required], select[required]')];
        const ready = requiredFields.every((field) => field.value.trim() !== '' && field.checkValidity());
        submit.disabled = !ready;
        submit.classList.toggle('cursor-not-allowed', !ready);
        submit.classList.toggle('bg-slate-300', !ready);
        submit.classList.toggle('text-slate-600', !ready);
        submit.classList.toggle('bg-emerald-600', ready);
        submit.classList.toggle('text-white', ready);
        submit.classList.toggle('hover:bg-emerald-700', ready);
        submit.textContent = ready ? 'Enviar cuadre para aprobación' : 'Complete el cuadre para continuar';
    };

    form.addEventListener('input', updateSubmitState);
    form.addEventListener('change', updateSubmitState);
    updateSubmitState();
});

const menuButton = document.querySelector('#profile-menu-button');
const menu = document.querySelector('#profile-menu');
const menuChevron = document.querySelector('#profile-menu-chevron');
const setProfileMenuOpen = (open, { restoreFocus = false } = {}) => {
    const wasOpen = menu && !menu.classList.contains('hidden');
    menu?.classList.toggle('hidden', !open);
    menuButton?.setAttribute('aria-expanded', String(Boolean(open)));
    menuButton?.setAttribute('aria-label', open ? 'Cerrar menú de usuario' : 'Abrir menú de usuario');
    menuChevron?.classList.toggle('rotate-180', Boolean(open));
    if (!open && wasOpen && restoreFocus) {
        menuButton?.focus({ preventScroll: true });
    }
};

const notificationButton = document.querySelector('#notification-menu-button');
const notificationMenu = document.querySelector('#notification-menu');
const setNotificationMenuOpen = (open, { restoreFocus = false } = {}) => {
    const wasOpen = notificationMenu && !notificationMenu.classList.contains('hidden');
    notificationMenu?.classList.toggle('hidden', !open);
    notificationButton?.setAttribute('aria-expanded', String(Boolean(open)));
    if (!open && wasOpen && restoreFocus) {
        notificationButton?.focus({ preventScroll: true });
    }
};

const licenseButton = document.querySelector('#license-menu-button');
const licensePopover = document.querySelector('#license-popover');
const setLicensePopoverOpen = (open, { restoreFocus = false } = {}) => {
    const wasOpen = licensePopover && !licensePopover.classList.contains('hidden');
    licensePopover?.classList.toggle('hidden', !open);
    licenseButton?.setAttribute('aria-expanded', String(Boolean(open)));
    if (!open && wasOpen && restoreFocus) {
        licenseButton?.focus({ preventScroll: true });
    }
};

const globalSearchButton = document.querySelector('#global-search-button');
const globalSearchPanel = document.querySelector('#global-search-panel');
const globalSearchInput = document.querySelector('#global-search-input');
const globalSearchResults = document.querySelector('#global-search-results');
const placeGlobalSearch = () => {
    if (!globalSearchButton || !globalSearchPanel) return;
    const rect = globalSearchButton.getBoundingClientRect();
    const width = Math.min(384, window.innerWidth - 16);
    const right = Math.max(8, window.innerWidth - rect.right);
    globalSearchPanel.style.width = `${width}px`;
    globalSearchPanel.style.top = `${Math.round(rect.bottom + 8)}px`;
    globalSearchPanel.style.right = `${Math.round(right)}px`;
    globalSearchPanel.style.left = 'auto';
};
const setGlobalSearchOpen = (open, { restoreFocus = false } = {}) => {
    if (!globalSearchPanel) return;
    const wasOpen = !globalSearchPanel.classList.contains('hidden');
    if (open) placeGlobalSearch();
    globalSearchPanel.classList.toggle('hidden', !open);
    globalSearchButton?.setAttribute('aria-expanded', String(Boolean(open)));
    if (open) {
        window.setTimeout(() => globalSearchInput?.focus(), 0);
    } else if (wasOpen && restoreFocus) {
        globalSearchButton?.focus({ preventScroll: true });
    }
};
const closeGlobalSearch = (opts) => setGlobalSearchOpen(false, opts);

window.addEventListener('resize', () => {
    if (globalSearchPanel && !globalSearchPanel.classList.contains('hidden')) placeGlobalSearch();
});

menuButton?.addEventListener('click', () => {
    const willOpen = Boolean(menu?.classList.contains('hidden'));
    setProfileMenuOpen(willOpen);
    if (willOpen) {
        setNotificationMenuOpen(false);
        setLicensePopoverOpen(false);
        closeGlobalSearch();
    }
});

notificationButton?.addEventListener('click', () => {
    const willOpen = Boolean(notificationMenu?.classList.contains('hidden'));
    setNotificationMenuOpen(willOpen);
    if (willOpen) {
        setProfileMenuOpen(false);
        closeGlobalSearch();
        setLicensePopoverOpen(false);
    }
});

licenseButton?.addEventListener('click', () => {
    const willOpen = Boolean(licensePopover?.classList.contains('hidden'));
    setLicensePopoverOpen(willOpen);
    if (willOpen) {
        setProfileMenuOpen(false);
        closeGlobalSearch();
        setNotificationMenuOpen(false);
    }
});

globalSearchButton?.addEventListener('click', (event) => {
    event.stopPropagation();
    const willOpen = Boolean(globalSearchPanel?.classList.contains('hidden'));
    setGlobalSearchOpen(willOpen);
    if (willOpen) {
        setProfileMenuOpen(false);
        setNotificationMenuOpen(false);
        setLicensePopoverOpen(false);
    }
});

const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

const renderGlobalSearchResults = (payload) => {
    if (!globalSearchResults) return;
    const groups = payload?.groups ?? [];
    if (groups.length === 0) {
        globalSearchResults.innerHTML = '<p class="px-2 py-6 text-center text-xs text-slate-400">Sin resultados para su búsqueda o permisos.</p>';
        return;
    }
    globalSearchResults.innerHTML = groups.map((group) => {
        const items = (group.items ?? []).map((item) => `
            <a href="${escapeHtml(item.url)}" class="block rounded-xl px-3 py-2.5 hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500" role="option">
                <p class="font-bold text-slate-800">${escapeHtml(item.title)}</p>
                <p class="mt-0.5 text-xs text-slate-500">${escapeHtml(item.subtitle ?? '')}</p>
            </a>
        `).join('');
        return `<div class="mb-2"><p class="px-2 py-1 text-[10px] font-black uppercase tracking-wider text-slate-400">${escapeHtml(group.label)}</p>${items}</div>`;
    }).join('');
};

let globalSearchTimer = null;
let globalSearchAbort = null;
let globalSearchSeq = 0;

const executeGlobalSearch = async (queryText, seq) => {
    const url = globalSearchInput?.getAttribute('data-search-url');
    if (!url || !globalSearchResults) return;
    if (globalSearchAbort) {
        globalSearchAbort.abort();
    }
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    globalSearchAbort = controller;
    globalSearchResults.setAttribute('aria-busy', 'true');
    globalSearchResults.innerHTML = '<p class="px-2 py-6 text-center text-xs font-medium text-slate-400">Buscando…</p>';
    try {
        const response = await fetch(`${url}?q=${encodeURIComponent(queryText)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controller?.signal,
        });
        if (!response.ok) throw new Error('search failed');
        const payload = await response.json();
        if (seq !== globalSearchSeq || (globalSearchInput?.value ?? '').trim() !== queryText) {
            return;
        }
        renderGlobalSearchResults(payload);
    } catch (error) {
        if (error?.name === 'AbortError' || seq !== globalSearchSeq) {
            return;
        }
        globalSearchResults.innerHTML = '<div class="px-2 py-5 text-center"><p class="text-xs font-semibold text-red-600">No se pudo completar la búsqueda.</p><button type="button" data-search-retry class="mt-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50">Reintentar</button></div>';
    } finally {
        if (seq === globalSearchSeq) {
            globalSearchResults.removeAttribute('aria-busy');
        }
    }
};

globalSearchInput?.addEventListener('input', () => {
    const url = globalSearchInput.getAttribute('data-search-url');
    if (!url) return;
    window.clearTimeout(globalSearchTimer);
    globalSearchSeq += 1;
    const seq = globalSearchSeq;
    const q = globalSearchInput.value.trim();
    if (q.length < 2) {
        globalSearchAbort?.abort();
        globalSearchAbort = null;
        if (globalSearchResults) {
            globalSearchResults.removeAttribute('aria-busy');
            globalSearchResults.innerHTML = '<p class="px-2 py-6 text-center text-xs text-slate-400">Escriba al menos 2 caracteres.</p>';
        }
        return;
    }
    globalSearchTimer = window.setTimeout(() => executeGlobalSearch(q, seq), 220);
});

globalSearchResults?.addEventListener('click', (event) => {
    if (event.target?.closest?.('[data-search-retry]')) {
        const q = (globalSearchInput?.value ?? '').trim();
        if (q.length >= 2) {
            globalSearchSeq += 1;
            executeGlobalSearch(q, globalSearchSeq);
        }
    }
});

document.addEventListener('click', (event) => {
    if (menu && !menu.contains(event.target) && !menuButton?.contains(event.target)) setProfileMenuOpen(false);
    if (notificationMenu && !notificationMenu.contains(event.target) && !notificationButton?.contains(event.target)) setNotificationMenuOpen(false);
    if (globalSearchPanel && !globalSearchPanel.contains(event.target) && !globalSearchButton?.contains(event.target)) closeGlobalSearch();
    if (licensePopover && !licensePopover.contains(event.target) && !licenseButton?.contains(event.target)) setLicensePopoverOpen(false);
});

const initLicenseTicker = () => {
    const wrapper = document.querySelector('#license-indicator-wrapper');
    if (!wrapper) return;

    const endsAt = parseInt(wrapper.getAttribute('data-ends-at') || '0', 10) * 1000;
    const startsAt = parseInt(wrapper.getAttribute('data-starts-at') || '0', 10) * 1000;
    const isExpired = wrapper.getAttribute('data-is-expired') === '1';
    const countdownEl = document.querySelector('#license-countdown-text');
    const circleEl = document.querySelector('#license-progress-circle');

    if (!endsAt || isExpired) return;

    const updateCountdown = () => {
        const now = Date.now();
        const span = endsAt > startsAt ? (endsAt - startsAt) : 0;
        const totalDuration = span > 0 ? span : (30 * 86400 * 1000);
        const remaining = Math.max(0, endsAt - now);

        if (remaining <= 0) {
            if (countdownEl) countdownEl.textContent = 'Licencia vencida';
            if (circleEl) circleEl.setAttribute('stroke-dashoffset', '56.55');
            return;
        }

        const totalHours = Math.floor(remaining / (1000 * 60 * 60));
        const days = Math.floor(totalHours / 24);
        const hours = totalHours % 24;

        if (countdownEl) {
            countdownEl.textContent = days > 0 ? `Renueva en ${days}d ${hours}h` : `Renueva en ${hours}h`;
        }

        const percent = Math.min(100, Math.max(0, (remaining / totalDuration) * 100));
        const circumference = 56.55;
        const offset = Math.max(0, Math.min(circumference, circumference * (1 - (percent / 100))));
        if (circleEl) {
            circleEl.setAttribute('stroke-dashoffset', offset.toFixed(2));
        }
    };

    updateCountdown();
    setInterval(updateCountdown, 60000);
};

const initResponsiveTables = () => {
    document.querySelectorAll('table[data-responsive-table]').forEach((table) => {
        const headers = [...table.querySelectorAll('thead th')].map((th) => th.textContent.replace(/\s+/g, ' ').trim());
        table.querySelectorAll('tbody tr').forEach((row) => {
            [...row.children].forEach((cell, index) => {
                if (cell.tagName !== 'TD' || cell.colSpan > 1 || cell.hasAttribute('data-label')) {
                    return;
                }
                if (headers[index]) {
                    cell.dataset.label = headers[index];
                }
            });
        });
    });
};

initResponsiveTables();
initLicenseTicker();

const sidebar = document.querySelector('#sidebar');
const overlay = document.querySelector('#sidebar-overlay');
const openSidebarButton = document.querySelector('#open-sidebar');
const closeSidebarButton = document.querySelector('#close-sidebar');
const mobileSidebarQuery = window.matchMedia('(max-width: 1279px)');
const sidebarSwipeDistance = 56;
const sidebarEdgeMin = 20;
const sidebarEdgeMax = 48;
const sidebarHorizontalRatio = 1.5;
const swipeExcludedSelector = '.overflow-x-auto, .table-scroll, [data-no-edge-swipe], input, select, textarea, [role="dialog"], [contenteditable="true"]';
let sidebarOpen = false;
let sidebarTouch = null;
let lastSidebarTrigger = null;

function isMobileSidebar() {
    return mobileSidebarQuery.matches;
}

const moveFocusOutOfSidebar = () => {
    if (!sidebar || !sidebar.contains(document.activeElement)) {
        return;
    }
    document.activeElement?.blur?.();
    (lastSidebarTrigger || openSidebarButton)?.focus?.({ preventScroll: true });
};

const setSidebarOpen = (open, { restoreFocus = true, trigger = null } = {}) => {
    const mobile = isMobileSidebar();
    const wasOpen = sidebarOpen;
    sidebarOpen = mobile ? Boolean(open) : true;
    const hideSidebar = mobile && !sidebarOpen;

    if (mobile && sidebarOpen && !wasOpen) {
        lastSidebarTrigger = trigger || document.activeElement || openSidebarButton;
    }

    if (hideSidebar) {
        if (restoreFocus || sidebar?.contains(document.activeElement)) {
            moveFocusOutOfSidebar();
        }
    }

    sidebar?.classList.toggle('-translate-x-full', !sidebarOpen);
    sidebar?.classList.toggle('is-open', sidebarOpen);
    overlay?.classList.toggle('is-visible', mobile && sidebarOpen);
    overlay?.setAttribute('aria-hidden', String(!mobile || !sidebarOpen));
    sidebar?.removeAttribute('aria-hidden');

    if (mobile && sidebarOpen) {
        sidebar?.setAttribute('role', 'dialog');
        sidebar?.setAttribute('aria-modal', 'true');
        sidebar?.removeAttribute('inert');
    } else if (hideSidebar) {
        sidebar?.removeAttribute('role');
        sidebar?.removeAttribute('aria-modal');
        sidebar?.setAttribute('inert', '');
    } else {
        sidebar?.removeAttribute('role');
        sidebar?.removeAttribute('aria-modal');
        sidebar?.removeAttribute('inert');
    }

    openSidebarButton?.setAttribute('aria-expanded', String(mobile && sidebarOpen));
    document.body.classList.toggle('sidebar-drawer-open', mobile && sidebarOpen);
    syncShellInert();

    if (mobile && sidebarOpen && !wasOpen) {
        const focusTarget = closeSidebarButton || getFocusableElements(sidebar)[0];
        focusTarget?.focus?.({ preventScroll: true });
    } else if (hideSidebar && restoreFocus && wasOpen) {
        (lastSidebarTrigger || openSidebarButton)?.focus?.({ preventScroll: true });
        lastSidebarTrigger = null;
    }
};

const resetSidebarAfterBreakpointChange = () => {
    clearSidebarTouch();
    setSidebarOpen(!isMobileSidebar(), { restoreFocus: false });
};

if (typeof mobileSidebarQuery.addEventListener === 'function') mobileSidebarQuery.addEventListener('change', resetSidebarAfterBreakpointChange);
else mobileSidebarQuery.addListener(resetSidebarAfterBreakpointChange);
window.addEventListener('orientationchange', resetSidebarAfterBreakpointChange);

setSidebarOpen(false, { restoreFocus: false });
openSidebarButton?.addEventListener('click', () => setSidebarOpen(true, { trigger: openSidebarButton }));
closeSidebarButton?.addEventListener('click', () => setSidebarOpen(false));
overlay?.addEventListener('click', () => setSidebarOpen(false));
sidebar?.querySelectorAll('a.nav-link').forEach((link) => link.addEventListener('click', () => {
    if (isMobileSidebar()) {
        moveFocusOutOfSidebar();
        setSidebarOpen(false, { restoreFocus: false });
    }
}));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Tab') {
        if (openModals.length > 0) {
            trapFocusInContainer(event, openModals[openModals.length - 1]);
            return;
        }
        if (sidebarOpen && isMobileSidebar()) {
            trapFocusInContainer(event, sidebar);
            return;
        }
    }

    if (event.key === 'Escape') {
        // Close ONLY the topmost active layer and restore focus to its trigger.
        if (openModals.length > 0) {
            event.preventDefault();
            closeAccessibleModal(openModals[openModals.length - 1]);
            return;
        }
        if (globalSearchPanel && !globalSearchPanel.classList.contains('hidden')) {
            event.preventDefault();
            closeGlobalSearch({ restoreFocus: true });
            return;
        }
        if (notificationMenu && !notificationMenu.classList.contains('hidden')) {
            event.preventDefault();
            setNotificationMenuOpen(false, { restoreFocus: true });
            return;
        }
        if (licensePopover && !licensePopover.classList.contains('hidden')) {
            event.preventDefault();
            setLicensePopoverOpen(false, { restoreFocus: true });
            return;
        }
        if (menu && !menu.classList.contains('hidden')) {
            event.preventDefault();
            setProfileMenuOpen(false, { restoreFocus: true });
            return;
        }
        if (sidebarOpen && isMobileSidebar()) {
            event.preventDefault();
            setSidebarOpen(false, { restoreFocus: true });
            return;
        }
    }

    if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
        if (openModals.length > 0 || (sidebarOpen && isMobileSidebar())) return;
        const tag = (event.target?.tagName ?? '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target?.isContentEditable) return;
        if (!globalSearchPanel) return;
        event.preventDefault();
        setGlobalSearchOpen(true);
        setProfileMenuOpen(false);
        setNotificationMenuOpen(false);
        setLicensePopoverOpen(false);
    }
});

const clamp = (value, minimum, maximum) => Math.min(Math.max(value, minimum), maximum);
function clearSidebarTouch() {
    sidebarTouch = null;
    sidebar?.classList.remove('is-dragging');
    sidebar?.style.removeProperty('transform');
    overlay?.style.removeProperty('opacity');
}

const isExcludedSwipeTarget = (target) => {
    if (!target || typeof target.closest !== 'function') return false;
    return Boolean(target.closest(swipeExcludedSelector));
};

const startSidebarTouch = (event) => {
    if (!sidebar || !isMobileSidebar() || event.touches.length !== 1 || openModals.length > 0) return;
    const touch = event.touches[0];
    const startsInsideSidebar = sidebar?.contains(event.target);
    const canOpen = !sidebarOpen
        && touch.clientX >= sidebarEdgeMin
        && touch.clientX <= sidebarEdgeMax
        && !isExcludedSwipeTarget(event.target);
    const canClose = sidebarOpen && (startsInsideSidebar || overlay?.contains(event.target));
    if (!canOpen && !canClose) return;

    sidebarTouch = { startX: touch.clientX, startY: touch.clientY, axis: null, opening: canOpen };
};
window.addEventListener('touchstart', startSidebarTouch, { passive: true });

window.addEventListener('touchmove', (event) => {
    if (!sidebarTouch || !sidebar) return;
    if (event.touches.length !== 1) {
        clearSidebarTouch();
        return;
    }
    const touch = event.touches[0];
    const deltaX = touch.clientX - sidebarTouch.startX;
    const deltaY = touch.clientY - sidebarTouch.startY;
    if (!sidebarTouch.axis && Math.hypot(deltaX, deltaY) > 10) {
        const absX = Math.abs(deltaX);
        const absY = Math.abs(deltaY);
        const validDirection = sidebarTouch.opening ? deltaX > 0 : deltaX < 0;
        if (absX >= absY * sidebarHorizontalRatio && validDirection) {
            sidebarTouch.axis = 'horizontal';
            sidebar.classList.add('is-dragging');
        } else {
            sidebarTouch.axis = 'vertical';
        }
    }
    if (sidebarTouch.axis !== 'horizontal') return;

    const width = sidebar.offsetWidth || window.innerWidth * 0.88;
    const progress = sidebarTouch.opening
        ? clamp(deltaX / width, 0, 1)
        : clamp(1 + deltaX / width, 0, 1);
    sidebar.style.transform = `translateX(${(progress - 1) * 100}%)`;
    if (overlay) overlay.style.opacity = String(progress * 0.6);
    event.preventDefault();
}, { passive: false });

window.addEventListener('touchend', (event) => {
    if (!sidebarTouch || event.changedTouches.length !== 1) return;
    const touch = event.changedTouches[0];
    const deltaX = touch.clientX - sidebarTouch.startX;
    const shouldOpen = sidebarTouch.opening
        ? deltaX >= sidebarSwipeDistance
        : deltaX > -sidebarSwipeDistance;
    const wasHorizontalSwipe = sidebarTouch.axis === 'horizontal';
    clearSidebarTouch();
    if (wasHorizontalSwipe) setSidebarOpen(shouldOpen, { restoreFocus: !shouldOpen });
}, { passive: true });
window.addEventListener('touchcancel', clearSidebarTouch, { passive: true });

// Visor y validación visual de contraseñas. La regla real también se valida en Laravel.
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;

    button.addEventListener('click', () => {
        const showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        button.setAttribute('aria-pressed', String(!showing));
        button.setAttribute('aria-label', `${showing ? 'Mostrar' : 'Ocultar'} ${input.name.replaceAll('_', ' ')}`);
        const text = button.querySelector('[data-password-toggle-text]');
        if (text) text.textContent = showing ? 'Mostrar' : 'Ocultar';
    });
});

document.querySelectorAll('[data-password-security]').forEach((panel) => {
    const password = document.getElementById(panel.dataset.passwordTarget);
    const confirmation = document.getElementById(panel.dataset.passwordConfirm);
    const strengthLabel = panel.querySelector('[data-password-strength-label]');
    const strengthBars = [...panel.querySelectorAll('.password-strength-bars span')];
    if (!password) return;

    const evaluatePassword = () => {
        const value = password.value;
        const rules = {
            length: value.length >= 12 && value.length <= 128,
            lowercase: /[a-z]/.test(value),
            uppercase: /[A-Z]/.test(value),
            number: /[0-9]/.test(value),
            symbol: /[^A-Za-z0-9\s]/.test(value),
            spaces: value.length > 0 && !/\s/.test(value),
            confirmation: value.length > 0 && confirmation?.value.length > 0 && value === confirmation.value,
        };

        Object.entries(rules).forEach(([name, valid]) => {
            const item = panel.querySelector(`[data-password-rule="${name}"]`);
            item?.classList.toggle('is-valid', valid);
        });

        const securityScore = ['length', 'lowercase', 'uppercase', 'number', 'symbol', 'spaces']
            .filter((name) => rules[name]).length;
        const level = value.length === 0 ? 0 : securityScore <= 2 ? 1 : securityScore <= 4 ? 2 : securityScore === 5 ? 3 : 4;
        const labels = ['Sin evaluar', 'Débil', 'Aceptable', 'Fuerte', 'Muy segura'];
        const levelClasses = ['is-weak', 'is-fair', 'is-strong', 'is-excellent'];

        if (strengthLabel) strengthLabel.textContent = labels[level];
        strengthBars.forEach((bar, index) => {
            bar.className = index < level ? levelClasses[level - 1] : '';
        });
    };

    password.addEventListener('input', evaluatePassword);
    confirmation?.addEventListener('input', evaluatePassword);
    evaluatePassword();
});

document.querySelectorAll('[data-permission-select-all]').forEach((button) => {
    button.addEventListener('click', () => {
        const target = document.getElementById(button.dataset.permissionSelectAll);
        target?.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => { checkbox.checked = true; });
    });
});

document.querySelectorAll('[data-permission-clear]').forEach((button) => {
    button.addEventListener('click', () => {
        const target = document.getElementById(button.dataset.permissionClear);
        target?.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => { checkbox.checked = false; });
    });
});

document.querySelectorAll('[data-check-scope]').forEach((button) => {
    button.addEventListener('click', () => {
        const root = document.getElementById(button.dataset.checkScope);
        const selector = button.dataset.checkSelector || 'input[type="checkbox"]:not(:disabled)';
        const checked = button.dataset.checkValue !== '0';
        root?.querySelectorAll(selector).forEach((checkbox) => { checkbox.checked = checked; });
    });
});

document.querySelectorAll('[data-rnc-lookup]').forEach((root) => {
    const input = root.querySelector('[data-rnc-input]');
    const legal = root.querySelector('[data-rnc-legal]');
    const trade = root.querySelector('[data-rnc-trade]');
    const status = root.querySelector('[data-rnc-status]');
    const url = root.dataset.rncUrl;
    let timer;
    let lookupSeq = 0;
    const lookup = async () => {
        const normalized = (input?.value || '').replace(/\D/g, '');
        if (!input || ![9, 11].includes(normalized.length)) return;
        lookupSeq += 1;
        const seq = lookupSeq;
        if (status) {
            status.textContent = 'Consultando RNC…';
            status.className = 'mt-1 block text-xs font-semibold text-blue-700';
        }
        try {
            const response = await fetch(`${url}?customer_tax_id=${encodeURIComponent(normalized)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (seq !== lookupSeq) return;
            if (!response.ok) {
                const message = result.errors?.customer_tax_id?.[0] || result.errors?.company_tax_id?.[0] || result.errors?.tax_id?.[0] || result.message || 'No fue posible verificar el RNC.';
                throw new Error(message);
            }
            input.value = result.tax_id;
            if (legal) {
                legal.value = result.legal_name;
                legal.readOnly = true;
            }
            if (trade && result.trade_name) trade.value = result.trade_name;
            if (status) {
                const activity = result.economic_activity ? ` · ${result.economic_activity}` : '';
                status.textContent = `RNC verificado · ${result.tax_status || 'ACTIVO'}${activity}`;
                status.className = 'mt-1 block text-xs font-semibold text-emerald-700';
            }
        } catch (error) {
            if (seq !== lookupSeq) return;
            if (legal) legal.readOnly = false;
            if (status) {
                status.textContent = error.message || 'No fue posible verificar el RNC.';
                status.className = 'mt-1 block text-xs font-semibold text-red-700';
            }
        }
    };
    input?.addEventListener('input', () => {
        if (legal) legal.readOnly = false;
        clearTimeout(timer);
        timer = setTimeout(lookup, 700);
    });
    input?.addEventListener('blur', lookup);
});

document.querySelectorAll('[data-license-term]').forEach((form) => {
    const plan = form.querySelector('[data-term-plan]');
    const cycle = form.querySelector('[data-term-cycle]');
    const start = form.querySelector('[data-term-start]');
    const end = form.querySelector('[data-term-end]');
    const name = form.querySelector('[data-term-name]');
    const users = form.querySelector('[data-term-users]');
    const fiscal = form.querySelector('[data-term-fiscal]');
    const extra = form.querySelector('[data-term-extra]');
    const pad = (value) => String(value).padStart(2, '0');
    const sync = (updateName = false) => {
        const option = plan?.selectedOptions?.[0];
        const days = cycle?.value === 'annual' ? 365 : Number(option?.dataset.monthlyDays || 30);
        if (start?.value && end) {
            const base = new Date(start.value);
            if (!Number.isNaN(base.getTime())) {
                base.setDate(base.getDate() + days);
                end.value = `${base.getFullYear()}-${pad(base.getMonth() + 1)}-${pad(base.getDate())}T${pad(base.getHours())}:${pad(base.getMinutes())}`;
            }
        }
        if (updateName && name && cycle) name.value = cycle.value === 'annual' ? 'Licencia comercial anual' : 'Licencia comercial mensual';
        if (option?.value) {
            if (users && option.dataset.users) users.value = option.dataset.users;
            if (fiscal && option.dataset.fiscal) fiscal.value = option.dataset.fiscal;
            if (extra && option.dataset.extra) extra.value = option.dataset.extra;
        }
    };
    plan?.addEventListener('change', () => sync(false));
    cycle?.addEventListener('change', () => sync(true));
    start?.addEventListener('change', () => sync(false));
});

document.querySelectorAll('[data-cycle-from-today]').forEach((form) => {
    const cycle = form.querySelector('[data-term-cycle]');
    const plan = form.querySelector('[data-term-plan]');
    const end = form.querySelector('[data-term-end]');
    const pad = (value) => String(value).padStart(2, '0');
    const apply = () => {
        if (!cycle || !end || cycle.value === '' || cycle.value === 'keep' || cycle.value === 'trial') return;
        const option = plan?.selectedOptions?.[0];
        const days = cycle.value === 'annual' ? 365 : Number(option?.dataset.monthlyDays || form.dataset.monthlyDays || 30);
        const base = new Date();
        base.setDate(base.getDate() + days);
        end.value = `${base.getFullYear()}-${pad(base.getMonth() + 1)}-${pad(base.getDate())}T${pad(base.getHours())}:${pad(base.getMinutes())}`;
    };
    cycle?.addEventListener('change', apply);
    plan?.addEventListener('change', apply);
});

document.querySelectorAll('[data-plan-modules]').forEach((root) => {
    root.addEventListener('change', (event) => {
        if (event.target.name !== 'module_ids[]') return;
        const card = event.target.closest('[data-module-card]');
        if (!card || event.target.checked) return;
        card.querySelectorAll('input[name="permission_ids[]"]:not(:disabled)').forEach((checkbox) => { checkbox.checked = false; });
    });
});

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

// Barras/progresos dinámicos y tanque 3D sin estilos en línea (compatibles con la CSP estricta).
const initTankGauges = () => {
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-tank-gauge]').forEach((gauge) => {
        const tankId = gauge.dataset.tankId || 'default';
        const targetLevel = clamp(Number(gauge.dataset.tankLevel || 0), 0, 100);
        const liquid = gauge.querySelector('[data-tank-liquid]');
        const reserveLine = gauge.querySelector('[data-tank-reserve-line]');
        const reorderLine = gauge.querySelector('[data-tank-reorder-line]');
        const reservePct = clamp(Number(gauge.dataset.tankReservePct || 0), 0, 100);
        const reorderPct = clamp(Number(gauge.dataset.tankReorderPct || 0), 0, 100);

        if (reserveLine) reserveLine.style.bottom = `${reservePct}%`;
        if (reorderLine) reorderLine.style.bottom = `${reorderPct}%`;

        if (!liquid) return;
        const storageKey = `glp-tank-level:${tankId}`;
        let previousLevel = null;
        try {
            const stored = window.sessionStorage.getItem(storageKey);
            if (stored !== null && !Number.isNaN(Number(stored))) {
                previousLevel = clamp(Number(stored), 0, 100);
            }
            window.sessionStorage.setItem(storageKey, targetLevel.toFixed(2));
        } catch {
            previousLevel = null;
        }

        if (!reducedMotion && previousLevel !== null && Math.abs(previousLevel - targetLevel) >= 0.05) {
            liquid.style.transition = 'none';
            liquid.style.height = `${previousLevel}%`;
            // Force reflow once before transitioning to confirmed target level.
            void liquid.offsetHeight;
            liquid.style.removeProperty('transition');
            requestAnimationFrame(() => {
                liquid.style.height = `${targetLevel}%`;
            });
        } else {
            liquid.style.transition = 'none';
            liquid.style.height = `${targetLevel}%`;
            requestAnimationFrame(() => liquid.style.removeProperty('transition'));
        }
    });
};

requestAnimationFrame(() => {
    document.querySelectorAll('[data-bar-width]').forEach((element) => {
        element.style.width = `${Number(element.dataset.barWidth) || 0}%`;
    });
    document.querySelectorAll('[data-bar-height]').forEach((element) => {
        element.style.height = `${Number(element.dataset.barHeight) || 0}%`;
    });
    initTankGauges();
});

const formExamples = {
    legal_name: 'Ej. Caribe Gas, SRL',
    trade_name: 'Ej. Caribe Gas',
    tax_id: 'Ej. RNC 1-01-12345-6',
    contact_name: 'Ej. Juan Pérez',
    phone: 'Ej. 809-555-0101',
    email: 'Ej. compras@proveedor.com',
    address: 'Ej. Av. Independencia, Santo Domingo',
    notes: 'Ej. Condiciones de entrega o crédito',
    document_number: 'Ej. FAC-000184 o CON-00452',
    supplier_name: 'Ej. Caribe Gas, SRL',
    supplier_id: 'Seleccione el proveedor que envía el camión',
    gallons_received: 'Ej. 4500.0000',
    unit_cost: 'Ej. 118.5000',
    volume_gallons: 'Ej. 1500.0000',
    level_percent: 'Se calcula automáticamente',
    observation: 'Ej. Lectura verificada después de la descarga',
    reason: 'Ej. Diferencia encontrada en verificación',
};
Object.entries(formExamples).forEach(([name, placeholder]) => {
    document.querySelectorAll(`[name="${name}"]:not([data-no-example])`).forEach((field) => {
        if (!field.getAttribute('placeholder')) field.setAttribute('placeholder', placeholder);
    });
});
