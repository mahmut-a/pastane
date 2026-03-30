/**
 * Admin Panel — Service Worker v3
 * 
 * Strateji:
 *   - PHP / API → network-only (her zaman güncel)
 *   - Google Fonts → network-only (SW müdahale etmez, tarayıcı kendi cache'ler)
 *   - Kendi statik asset'lerimiz → stale-while-revalidate (hızlı + güncel)
 *   - Offline fallback sayfası
 */

const ADMIN_CACHE = 'admin-cache-v3';
const OFFLINE_URL = '/admin/offline.html';

// Install — offline sayfasını cache'le
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(ADMIN_CACHE).then(cache => cache.add(OFFLINE_URL))
    );
    self.skipWaiting();
});

// Activate — eski cache'leri temizle
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys =>
            Promise.all(
                keys.filter(key => key !== ADMIN_CACHE)
                    .map(key => caches.delete(key))
            )
        )
    );
    self.clients.claim();
});

// Fetch
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);

    // ── 1. External istekler → SW müdahale ETMESİN ──
    if (url.origin !== self.location.origin) {
        return;
    }

    // ── 2. PHP / API → network-only, offline fallback ──
    if (url.pathname.endsWith('.php') || url.pathname.includes('/api/')) {
        event.respondWith(
            fetch(event.request).catch(() => {
                // API ise JSON hata, sayfa ise offline.html
                if (event.request.headers.get('Accept')?.includes('application/json') || url.pathname.includes('/api/')) {
                    return new Response(JSON.stringify({ success: false, message: 'Çevrimdışısınız' }), {
                        headers: { 'Content-Type': 'application/json' }
                    });
                }
                return caches.match(OFFLINE_URL);
            })
        );
        return;
    }

    // ── 3. Kendi statik asset'lerimiz → stale-while-revalidate ──
    if (url.pathname.match(/\.(css|js|woff2?|png|jpg|webp|svg|ico)$/)) {
        event.respondWith(
            caches.open(ADMIN_CACHE).then(cache => {
                return cache.match(event.request).then(cached => {
                    const networkFetch = fetch(event.request).then(response => {
                        if (response.ok) {
                            cache.put(event.request, response.clone());
                        }
                        return response;
                    }).catch(() => cached);

                    return cached || networkFetch;
                });
            })
        );
        return;
    }

    // ── 4. Diğer → network, offline fallback ──
    event.respondWith(
        fetch(event.request).catch(() => caches.match(OFFLINE_URL))
    );
});
