import './bootstrap';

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
notificationButton?.addEventListener('click', () => { const open = !notificationMenu.classList.contains('hidden'); notificationMenu.classList.toggle('hidden'); notificationButton.setAttribute('aria-expanded', String(!open)); });
document.addEventListener('click', (event) => { if (menu && !menu.contains(event.target) && !menuButton?.contains(event.target)) setProfileMenuOpen(false); if (notificationMenu && !notificationMenu.contains(event.target) && !notificationButton?.contains(event.target)) notificationMenu.classList.add('hidden'); });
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
const setSidebarOpen = (open, { restoreFocus = true } = {}) => {
    const mobile = isMobileSidebar();
    sidebarOpen = mobile ? open : true;
    sidebar?.classList.toggle('-translate-x-full', !sidebarOpen);
    sidebar?.classList.toggle('is-open', sidebarOpen);
    overlay?.classList.toggle('is-visible', mobile && sidebarOpen);
    overlay?.setAttribute('aria-hidden', String(!mobile || !sidebarOpen));
    sidebar?.setAttribute('aria-hidden', String(mobile && !sidebarOpen));
    openSidebarButton?.setAttribute('aria-expanded', String(mobile && sidebarOpen));
    document.body.classList.toggle('sidebar-drawer-open', mobile && sidebarOpen);

    if (!sidebarOpen && restoreFocus) openSidebarButton?.focus({ preventScroll: true });
};

const resetSidebarAfterBreakpointChange = () => setSidebarOpen(!isMobileSidebar(), { restoreFocus: false });
if (typeof mobileSidebarQuery.addEventListener === 'function') mobileSidebarQuery.addEventListener('change', resetSidebarAfterBreakpointChange);
else mobileSidebarQuery.addListener(resetSidebarAfterBreakpointChange);
setSidebarOpen(false, { restoreFocus: false });
openSidebarButton?.addEventListener('click', () => setSidebarOpen(true));
closeSidebarButton?.addEventListener('click', () => setSidebarOpen(false));
overlay?.addEventListener('click', () => setSidebarOpen(false));
sidebar?.querySelectorAll('a.nav-link').forEach((link) => link.addEventListener('click', () => {
    if (isMobileSidebar()) setSidebarOpen(false, { restoreFocus: false });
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
    const startsInsideSidebar = sidebar.contains(event.target);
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

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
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
