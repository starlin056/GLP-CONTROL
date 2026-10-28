/* GLP Control · Service Worker de la shell PWA
 * v1.2.0 · Precarga tolerante a fallos.
 *
 * IMPORTANTE: este archivo NO usa cache.addAll(). addAll() aborta la instalacion
 * completa del service worker si UNA sola URL responde 404 (por ejemplo
 * /manifest.json o /favicon.ico). Aqui cada recurso se guarda por separado y
 * cualquier fallo se ignora, de modo que el service worker siempre se instala.
 */
const CACHE_NAME = 'glp-control-shell-v1.2.0';

/* Recursos de la shell. Todos son opcionales: si alguno falta, se ignora. */
const PRECACHE = [
    './manifest.json',
    './manifest.webmanifest',
    './favicon.svg',
    './favicon.ico',
    './icons/icon-192.png',
    './icons/icon-512.png',
];

/* Guarda una URL en la cache solo si la respuesta es valida. Nunca lanza. */
const cacheUrl = async (cache, url, storeAs) => {
    try {
        const response = await fetch(url, { cache: 'no-cache' });

        if (!response || !response.ok || response.status >= 300) {
            return false;
        }

        await cache.put(storeAs || url, response.clone());

        return true;
    } catch (error) {
        return false;
    }
};

/* Descarga la shell completa sin bloquear la instalacion por un 404. */
const precacheShell = async (cache) => {
    const results = await Promise.all(
        PRECACHE.map((url) => cacheUrl(cache, url))
    );

    const manifestIndex = PRECACHE.indexOf('./manifest.json');
    const manifestStored = manifestIndex === -1 ? true : results[manifestIndex];

    /* Si ./manifest.json no existe en el servidor, guardamos el alias
       ./manifest.webmanifest bajo ambas claves para que la app siga siendo
       instalable y funcione sin conexion. */
    if (!manifestStored) {
        await cacheUrl(cache, './manifest.webmanifest', './manifest.json');
    }
};

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => precacheShell(cache))
            .catch(() => undefined)
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key !== CACHE_NAME)
                    .map((key) => caches.delete(key))
            ))
            .catch(() => undefined)
            .then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (event.data === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    const isAsset = url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/icons/')
        || url.pathname === '/favicon.svg'
        || url.pathname === '/favicon.ico'
        || url.pathname === '/manifest.json'
        || url.pathname === '/manifest.webmanifest';

    if (isAsset) {
        event.respondWith(
            caches.match(request).then((cached) => {
                const network = fetch(request).then((response) => {
                    if (response.ok && !response.redirected) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(request, copy)).catch(() => undefined);
                    }
                    return response;
                }).catch(() => cached);

                /* Cache primero y refresco en segundo plano. */
                return cached || network.then((response) => response || Response.error());
            })
        );
        return;
    }

    if (request.mode === 'navigate' || (request.headers.get('accept') || '').includes('text/html')) {
        event.respondWith(
            fetch(request).then((response) => {
                if (response.ok && url.pathname === '/' && !response.redirected) {
                    const copy = response.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, copy)).catch(() => undefined);
                }
                return response;
            }).catch(() => caches.match('/').then((cached) => cached || caches.match(request)))
        );
    }
});
