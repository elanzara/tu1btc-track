/* App instalable: lo único que hace es mostrar "Sin conexión" cuando no hay internet.
   No guarda páginas, operaciones ni respuestas del servidor: todo se pide siempre a la red.
   Si cambia sin-conexion.html o el ícono, subir el número de CACHE. */
'use strict';
const CACHE = 'tu1btc-app-2';
const OFFLINE = 'sin-conexion.html';
const FILES = [OFFLINE, 'assets/img/app/icono-192.png'];

self.addEventListener('install', (ev) => {
    ev.waitUntil(caches.open(CACHE)
        .then((c) => c.addAll(FILES.map((f) => new Request(f, { cache: 'reload' }))))
        .then(() => self.skipWaiting()));
});

self.addEventListener('activate', (ev) => {
    // En el mismo dominio hay otro sistema: se borran solo los cachés de esta app.
    ev.waitUntil(caches.keys()
        .then((keys) => Promise.all(keys.filter((k) => k.startsWith('tu1btc-app-') && k !== CACHE).map((k) => caches.delete(k))))
        .then(() => self.clients.claim()));
});

/** Página sin conexión, con las rutas de la carpeta donde está instalada la app. */
const offline = async () => {
    const r = await caches.match(OFFLINE, { cacheName: CACHE });
    if (!r) return Response.error();
    const html = (await r.text()).replaceAll('/tu1btc-track/', new URL(self.registration.scope).pathname);
    return new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
};

self.addEventListener('fetch', (ev) => {
    if (ev.request.mode === 'navigate') {
        ev.respondWith(fetch(ev.request).catch(offline));
    } else if (ev.request.url === new URL(FILES[1], self.registration.scope).href) {
        ev.respondWith(fetch(ev.request).catch(() => caches.match(FILES[1], { cacheName: CACHE }).then((r) => r || Response.error())));
    }
});
