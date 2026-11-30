// Service worker du mode hors ligne de la crèche.
//
// Il ne s'occupe QUE de la page hors ligne ({{ $pageUrl }}) : réseau d'abord, et la copie
// locale seulement si le réseau est coupé. Toutes les autres requêtes passent sans lui
// (pas de « cache d'abord » : une mise à jour du site est toujours visible).
const CACHE = 'creche-offline-v1';
const PAGE = @json($pageUrl);

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter(key => key.startsWith('creche-offline-') && key !== CACHE).map(key => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin || url.pathname !== PAGE) {
        return; // pas concerné : le navigateur traite la requête normalement
    }

    event.respondWith((async () => {
        try {
            const response = await fetch(event.request);
            // On ne garde qu'une vraie page (pas une redirection vers la connexion).
            if (response.ok && ! response.redirected) {
                const cache = await caches.open(CACHE);
                await cache.put(PAGE, response.clone());
            }
            return response;
        } catch (error) {
            const cached = await caches.match(PAGE);
            return cached || new Response('Hors ligne : ouvrez cette page une première fois avec du réseau.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
        }
    })());
});
