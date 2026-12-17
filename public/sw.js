// Each production build registers its own version. Keep the previous worker
// active until every page and fingerprinted asset is available offline.
const CACHE = 'faltou-v5-' + new URL(self.location.href).searchParams.get('build');
const PAGES = ['/', '/falta-eletricidade', '/falta-agua', '/contactos',
    '/guia-falta-eletricidade', '/guia-falta-agua', '/guia-kit-emergencia', '/guia-indemnizacao'];
const STATIC = ['/favicon.png', '/images/icon.png', '/manifest.json'];

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const response = await fetch('/build/manifest.json', { cache: 'no-store' });
        if (!response.ok) throw new Error('Manifesto indisponível');
        const entries = Object.values(await response.json());
        const assets = entries.flatMap(entry => [entry.file, ...entry.css || [], ...entry.assets || []]);
        const cache = await caches.open(CACHE);
        const paths = [...PAGES, ...STATIC, ...new Set(assets.map(file => '/build/' + file))];
        await cache.addAll(paths.map(path => new Request(path, { cache: 'reload' })));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names.filter(name => name.startsWith('faltou-v') && name !== CACHE)
            .map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (request.mode === 'navigate' && PAGES.includes(url.pathname)) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE);
            try {
                const response = await fetch(request, { signal: AbortSignal.timeout(4500) });
                if (response.ok && response.headers.get('content-type')?.includes('text/html') && !response.redirected) {
                    await cache.put(url.pathname, response.clone()).catch(() => {});
                }
                if (response.status < 500) return response;
            } catch { /* Offline or slow connection */ }
            return await cache.match(url.pathname, { ignoreVary: true }) ||
                new Response('Página indisponível. Volte a tentar com ligação à internet.', {
                    status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' },
                });
        })());
    } else if (url.pathname.startsWith('/build/assets/') || STATIC.includes(url.pathname)) {
        event.respondWith(caches.open(CACHE).then(async cache => await cache.match(request) || fetch(request)));
    }
    // Live data is managed by the application's dated local snapshots.
});
