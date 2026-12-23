(() => {
    const DISMISS_KEY = 'glp-control-pwa-install-dismissed-until';
    const DISMISS_DAYS = 14;
    const SHOW_DELAY_MS = 800;
    const COMPACT_QUERY = '(max-width: 1024px)';

    let deferredPrompt = null;
    let showTimer = null;

    const banner = document.querySelector('[data-pwa-install]');
    const installButton = document.querySelector('[data-pwa-install-btn]');
    const dismissButton = document.querySelector('[data-pwa-install-dismiss]');
    const iosSteps = document.querySelector('[data-pwa-ios-steps]');
    const manualSteps = document.querySelector('[data-pwa-manual-steps]');
    const compactMedia = window.matchMedia(COMPACT_QUERY);

    if (!banner) {
        return;
    }

    const registerServiceWorker = async () => {
        if (!('serviceWorker' in navigator)) {
            return null;
        }

        try {
            const metaSw = document.querySelector('meta[name="service-worker-url"]');
            const metaScope = document.querySelector('meta[name="service-worker-scope"]');
            const swUrl = metaSw ? metaSw.getAttribute('content') : '/sw.js';
            const swScope = metaScope ? metaScope.getAttribute('content') : undefined;
            return await navigator.serviceWorker.register(swUrl, swScope ? { scope: swScope } : undefined);
        } catch (error) {
            console.warn('No se pudo registrar el service worker de GLP Control.', error);
            return null;
        }
    };

    // Register early so Chrome can offer the native install prompt sooner.
    registerServiceWorker();

    const isStandalone = () => {
        if (window.matchMedia('(display-mode: standalone)').matches) {
            return true;
        }

        return Boolean(window.navigator.standalone);
    };

    const isCompactViewport = () => compactMedia.matches;

    const isIosSafari = () => {
        const ua = window.navigator.userAgent || '';
        const isIos = /iPad|iPhone|iPod/.test(ua)
            || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
        const isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS|Chrome|Android/.test(ua);

        return isIos && isSafari;
    };

    const isDismissed = () => {
        const until = Number(window.localStorage.getItem(DISMISS_KEY) || 0);
        return Number.isFinite(until) && until > Date.now();
    };

    const rememberDismiss = () => {
        const until = Date.now() + (DISMISS_DAYS * 24 * 60 * 60 * 1000);
        window.localStorage.setItem(DISMISS_KEY, String(until));
    };

    const hideBanner = () => {
        banner.setAttribute('hidden', '');
    };

    const setStepsVisibility = ({ showIos = false } = {}) => {
        if (iosSteps) {
            iosSteps.toggleAttribute('hidden', !showIos);
        }

        // Never show "do it from the browser menu" — user wants one-tap install.
        if (manualSteps) {
            manualSteps.setAttribute('hidden', '');
        }
    };

    const configureInstallMode = ({ native = false, ios = false } = {}) => {
        if (installButton) {
            installButton.toggleAttribute('hidden', !native);
        }

        setStepsVisibility({ showIos: ios && !native });
    };

    const isPosCheckoutRoute = () => {
        const path = window.location.pathname || '';
        return path === '/sales' || path.endsWith('/sales');
    };

    const baseCanShow = () => !isStandalone() && !isDismissed() && isCompactViewport() && !isPosCheckoutRoute();

    const showNativeBanner = () => {
        if (!baseCanShow() || !deferredPrompt) {
            return;
        }

        configureInstallMode({ native: true });
        banner.removeAttribute('hidden');
    };

    const showIosBanner = () => {
        if (!baseCanShow() || !isIosSafari()) {
            return;
        }

        configureInstallMode({ ios: true });
        banner.removeAttribute('hidden');
    };

    const scheduleNativeShow = () => {
        window.clearTimeout(showTimer);

        if (!baseCanShow() || !deferredPrompt) {
            hideBanner();
            return;
        }

        showTimer = window.setTimeout(() => {
            showNativeBanner();
        }, SHOW_DELAY_MS);
    };

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        scheduleNativeShow();
    });

    installButton?.addEventListener('click', async () => {
        if (!deferredPrompt) {
            return;
        }

        try {
            deferredPrompt.prompt();
            await deferredPrompt.userChoice;
        } catch (error) {
            console.warn('No se pudo abrir el instalador de GLP Control.', error);
        }

        deferredPrompt = null;
        hideBanner();
    });

    dismissButton?.addEventListener('click', () => {
        rememberDismiss();
        hideBanner();
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        window.localStorage.removeItem(DISMISS_KEY);
        hideBanner();
    });

    const onViewportChange = () => {
        if (!baseCanShow()) {
            hideBanner();
            return;
        }

        if (deferredPrompt) {
            scheduleNativeShow();
            return;
        }

        if (isIosSafari()) {
            showIosBanner();
            return;
        }

        hideBanner();
    };

    if (typeof compactMedia.addEventListener === 'function') {
        compactMedia.addEventListener('change', onViewportChange);
    } else if (typeof compactMedia.addListener === 'function') {
        compactMedia.addListener(onViewportChange);
    }

    window.addEventListener('resize', onViewportChange);

    // iOS has no native install API — only show share instructions there.
    if (isIosSafari() && baseCanShow()) {
        window.setTimeout(showIosBanner, SHOW_DELAY_MS);
    }
})();
