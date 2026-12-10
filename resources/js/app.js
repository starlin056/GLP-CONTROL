import './bootstrap';
import { initFiscalBackupForms } from './fiscal-backup';
import { initInvoiceExports } from './invoice-exports';

const initExportModules = () => {
    initFiscalBackupForms();
    initInvoiceExports();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initExportModules);
} else {
    initExportModules();
}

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
const setProfileMenuOpen = (open) => {
    menu?.classList.toggle('hidden', !open);
    menuButton?.setAttribute('aria-expanded', String(open));
    menuButton?.setAttribute('aria-label', open ? 'Cerrar menú de usuario' : 'Abrir menú de usuario');
    menuChevron?.classList.toggle('rotate-180', open);
};
menuButton?.addEventListener('click', () => setProfileMenuOpen(menu?.classList.contains('hidden')));
const notificationButton = document.querySelector('#notification-menu-button');
const notificationMenu = document.querySelector('#notification-menu');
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
const setGlobalSearchOpen = (open) => {
    if (!globalSearchPanel) return;
    if (open) placeGlobalSearch();
    globalSearchPanel.classList.toggle('hidden', !open);
    globalSearchButton?.setAttribute('aria-expanded', String(open));
    if (open) {
        window.setTimeout(() => globalSearchInput?.focus(), 0);
    }
};
const closeGlobalSearch = () => setGlobalSearchOpen(false);
window.addEventListener('resize', () => {
    if (globalSearchPanel && !globalSearchPanel.classList.contains('hidden')) placeGlobalSearch();
});

notificationButton?.addEventListener('click', () => {
    const open = !notificationMenu.classList.contains('hidden');
    notificationMenu.classList.toggle('hidden');
    notificationButton.setAttribute('aria-expanded', String(!open));
    if (!open) {
        setProfileMenuOpen(false);
        closeGlobalSearch();
        licensePopover?.classList.add('hidden');
        licenseButton?.setAttribute('aria-expanded', 'false');
    }
});

const licenseButton = document.querySelector('#license-menu-button');
const licensePopover = document.querySelector('#license-popover');
licenseButton?.addEventListener('click', () => {
    const open = !licensePopover.classList.contains('hidden');
    licensePopover.classList.toggle('hidden');
    licenseButton.setAttribute('aria-expanded', String(!open));
    if (!open) {
        setProfileMenuOpen(false);
        closeGlobalSearch();
        notificationMenu?.classList.add('hidden');
    }
});

globalSearchButton?.addEventListener('click', (event) => {
    event.stopPropagation();
    const open = globalSearchPanel?.classList.contains('hidden');
    setGlobalSearchOpen(Boolean(open));
    if (open) {
        setProfileMenuOpen(false);
        notificationMenu?.classList.add('hidden');
        notificationButton?.setAttribute('aria-expanded', 'false');
        licensePopover?.classList.add('hidden');
        licenseButton?.setAttribute('aria-expanded', 'false');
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
globalSearchInput?.addEventListener('input', () => {
    const url = globalSearchInput.getAttribute('data-search-url');
    if (!url) return;
    window.clearTimeout(globalSearchTimer);
    const q = globalSearchInput.value.trim();
    if (q.length < 2) {
        globalSearchResults.innerHTML = '<p class="px-2 py-6 text-center text-xs text-slate-400">Escriba al menos 2 caracteres.</p>';
        return;
    }
    globalSearchTimer = window.setTimeout(async () => {
        try {
            const response = await fetch(`${url}?q=${encodeURIComponent(q)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('search failed');
            renderGlobalSearchResults(await response.json());
        } catch {
            globalSearchResults.innerHTML = '<p class="px-2 py-6 text-center text-xs text-red-500">No se pudo completar la búsqueda.</p>';
        }
    }, 220);
});

document.addEventListener('click', (event) => {
    if (menu && !menu.contains(event.target) && !menuButton?.contains(event.target)) setProfileMenuOpen(false);
    if (notificationMenu && !notificationMenu.contains(event.target) && !notificationButton?.contains(event.target)) notificationMenu.classList.add('hidden');
    if (globalSearchPanel && !globalSearchPanel.contains(event.target) && !globalSearchButton?.contains(event.target)) closeGlobalSearch();
    if (licensePopover && !licensePopover.contains(event.target) && !licenseButton?.contains(event.target)) {
        licensePopover.classList.add('hidden');
        licenseButton?.setAttribute('aria-expanded', 'false');
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setProfileMenuOpen(false);
        closeGlobalSearch();
        notificationMenu?.classList.add('hidden');
        if (licensePopover) {
            licensePopover.classList.add('hidden');
            licenseButton?.setAttribute('aria-expanded', 'false');
        }
    }
    if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
        const tag = (event.target?.tagName ?? '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target?.isContentEditable) return;
        event.preventDefault();
        setGlobalSearchOpen(true);
        setProfileMenuOpen(false);
        notificationMenu?.classList.add('hidden');
    }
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
                if (cell.tagName !== 'TD' || cell.dataset.label) {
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
const sidebarEdgeDistance = 40;
let sidebarOpen = false;
let sidebarTouch = null;

const isMobileSidebar = () => mobileSidebarQuery.matches;
const moveFocusOutOfSidebar = () => {
    if (!sidebar || !sidebar.contains(document.activeElement)) {
        return;
    }
    document.activeElement?.blur?.();
    openSidebarButton?.focus({ preventScroll: true });
};
const setSidebarOpen = (open, { restoreFocus = true } = {}) => {
    const mobile = isMobileSidebar();
    sidebarOpen = mobile ? open : true;
    const hideSidebar = mobile && !sidebarOpen;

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
    if (hideSidebar) {
        sidebar?.setAttribute('inert', '');
    } else {
        sidebar?.removeAttribute('inert');
    }
    openSidebarButton?.setAttribute('aria-expanded', String(mobile && sidebarOpen));
    document.body.classList.toggle('sidebar-drawer-open', mobile && sidebarOpen);

    if (!sidebarOpen && restoreFocus && !hideSidebar) {
        openSidebarButton?.focus({ preventScroll: true });
    }
};

const resetSidebarAfterBreakpointChange = () => setSidebarOpen(!isMobileSidebar(), { restoreFocus: false });
if (typeof mobileSidebarQuery.addEventListener === 'function') mobileSidebarQuery.addEventListener('change', resetSidebarAfterBreakpointChange);
else mobileSidebarQuery.addListener(resetSidebarAfterBreakpointChange);
setSidebarOpen(false, { restoreFocus: false });
openSidebarButton?.addEventListener('click', () => setSidebarOpen(true));
closeSidebarButton?.addEventListener('click', () => setSidebarOpen(false));
overlay?.addEventListener('click', () => setSidebarOpen(false));
sidebar?.querySelectorAll('a.nav-link').forEach((link) => link.addEventListener('click', () => {
    if (isMobileSidebar()) {
        moveFocusOutOfSidebar();
        setSidebarOpen(false, { restoreFocus: false });
    }
}));
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebarOpen && isMobileSidebar()) setSidebarOpen(false);
});

const clamp = (value, minimum, maximum) => Math.min(Math.max(value, minimum), maximum);
const clearSidebarTouch = () => {
    sidebarTouch = null;
    sidebar?.classList.remove('is-dragging');
    sidebar?.style.removeProperty('transform');
    overlay?.style.removeProperty('opacity');
};

const startSidebarTouch = (event) => {
    if (!sidebar || !isMobileSidebar() || event.touches.length !== 1) return;
    const touch = event.touches[0];
    const startsInsideSidebar = sidebar?.contains(event.target);
    const canOpen = !sidebarOpen && touch.clientX <= sidebarEdgeDistance;
    const canClose = sidebarOpen && (startsInsideSidebar || overlay?.contains(event.target));
    if (!canOpen && !canClose) return;

    sidebarTouch = { startX: touch.clientX, startY: touch.clientY, axis: null, opening: canOpen };
    sidebar.classList.add('is-dragging');
};
window.addEventListener('touchstart', startSidebarTouch, { passive: true });

window.addEventListener('touchmove', (event) => {
    if (!sidebarTouch || event.touches.length !== 1 || !sidebar) return;
    const touch = event.touches[0];
    const deltaX = touch.clientX - sidebarTouch.startX;
    const deltaY = touch.clientY - sidebarTouch.startY;
    if (!sidebarTouch.axis && Math.hypot(deltaX, deltaY) > 8) sidebarTouch.axis = Math.abs(deltaX) > Math.abs(deltaY) ? 'horizontal' : 'vertical';
    if (sidebarTouch.axis !== 'horizontal') return;

    const width = sidebar.offsetWidth || window.innerWidth * .88;
    const progress = sidebarTouch.opening
        ? clamp(deltaX / width, 0, 1)
        : clamp(1 + deltaX / width, 0, 1);
    sidebar.style.transform = `translateX(${(progress - 1) * 100}%)`;
    if (overlay) overlay.style.opacity = String(progress * .6);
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
    const lookup = async () => {
        const normalized = (input?.value || '').replace(/\D/g, '');
        if (!input || ![9, 11].includes(normalized.length)) return;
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

// Barras/progresos dinámicos sin estilos en línea (compatibles con la CSP estricta).
requestAnimationFrame(() => {
    document.querySelectorAll('[data-bar-width]').forEach((element) => {
        element.style.width = `${Number(element.dataset.barWidth) || 0}%`;
    });
    document.querySelectorAll('[data-bar-height]').forEach((element) => {
        element.style.height = `${Number(element.dataset.barHeight) || 0}%`;
    });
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

// Navegación interna del módulo Empresa: evita una pantalla excesivamente larga.
if (window.location.pathname.endsWith('/company')) {
    const main = document.querySelector('main');
    const panels = main ? [...main.children].filter((element) => element.matches('div.grid, section.mt-6')) : [];
    if (main && panels.length >= 3) {
        const tabs = document.createElement('div');
        tabs.className = 'mb-6 flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm';
        const names = ['Datos de empresa', 'Comprobantes fiscales', 'Plantillas de factura'];
        names.forEach((name, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = name;
            button.className = 'company-tab rounded-xl px-4 py-2.5 text-sm font-bold transition';
            button.addEventListener('click', () => {
                panels.forEach((panel, panelIndex) => panel.classList.toggle('hidden', panelIndex !== index));
                tabs.querySelectorAll('.company-tab').forEach((tab, tabIndex) => tab.classList.toggle('company-tab-active', tabIndex === index));
            });
            tabs.appendChild(button);
        });
        main.insertBefore(tabs, panels[0]);
        panels.forEach((panel, index) => panel.classList.toggle('hidden', index !== 0));
        tabs.querySelector('.company-tab')?.classList.add('company-tab-active');
    }
}
