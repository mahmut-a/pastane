// Service Worker for Öz Diyarbakır Pastanesi PWA
const CACHE_NAME = 'oz-diyarbakir-v8';
const STATIC_CACHE = 'static-v8';
const DYNAMIC_CACHE = 'dynamic-v8';

// Static assets to cache immediately
const STATIC_ASSETS = [
    '/',
    '/index.html',
    '/products.html',
    '/contact.html',
    '/about.html',
    '/references.html',
    '/privacy.html',
    '/terms.html',
    '/summary.html',
    '/404.html',
    '/css/styles.css',
    '/css/home.css',
    '/css/products.css',
    '/css/contact.css',
    '/css/about.css',
    '/css/references.css',
    '/css/cart.css',
    '/js/config.js',
    '/js/utils.js',
    '/js/data.js',
    '/js/i18n.js',
    '/js/app.js',
    '/js/components/loader.js',
    '/js/components/header.js',
    '/js/components/footer.js',
    '/js/components/popup.js',
    '/js/components/reviews.js',
    '/css/reviews.css',
    '/img/logo.svg',
    '/img/logo.ico',
    '/img/pastane-inside.webp',
    '/data/translations/tr.json',
    '/data/translations/en.json',
    '/data/translations/de.json',
    '/manifest.json'
];

// Install event - cache static assets
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => {
                return cache.addAll(STATIC_ASSETS);
            })
            .then(() => self.skipWaiting())
            .catch((err) => console.log('[SW] Cache failed:', err))
    );
});

// Activate event - clean old caches
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames
                    .filter((name) => name !== STATIC_CACHE && name !== DYNAMIC_CACHE)
                    .map((name) => {
                        return caches.delete(name);
                    })
            );
        }).then(() => self.clients.claim())
    );
});

// Fetch event - Network-first for HTML/JSON, Cache-first for static assets
self.addEventListener('fetch', (event) => {
    // Skip non-GET requests
    if (event.request.method !== 'GET') return;

    // Skip external URLs and admin API calls
    if (!event.request.url.startsWith(self.location.origin) || event.request.url.includes('/admin/api/')) return;

    const url = new URL(event.request.url);

    // Network-first for HTML pages and JSON data (always fresh)
    if (event.request.headers.get('accept')?.includes('text/html') ||
        url.pathname.endsWith('.json')) {
        event.respondWith(
            fetch(event.request)
                .then((networkResponse) => {
                    // Cache the fresh response
                    const clone = networkResponse.clone();
                    caches.open(DYNAMIC_CACHE).then((cache) => {
                        cache.put(event.request, clone);
                    });
                    return networkResponse;
                })
                .catch(() => {
                    // Offline: try cache
                    return caches.match(event.request)
                        .then((cached) => cached || caches.match('/index.html'));
                })
        );
        return;
    }

    // Cache-first for static assets (CSS, JS, images)
    event.respondWith(
        caches.match(event.request)
            .then((cachedResponse) => {
                if (cachedResponse) return cachedResponse;

                return fetch(event.request)
                    .then((networkResponse) => {
                        if (!networkResponse || networkResponse.status !== 200) {
                            return networkResponse;
                        }
                        const clone = networkResponse.clone();
                        caches.open(DYNAMIC_CACHE).then((cache) => {
                            cache.put(event.request, clone);
                        });
                        return networkResponse;
                    })
                    .catch(() => null);
            })
    );
});

// Background sync for orders (future feature)
self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-orders') {
        console.log('[SW] Background sync: orders');
    }
});

// Push notification handler (future feature)
self.addEventListener('push', (event) => {
    const data = event.data?.json() || {};
    const title = data.title || 'Öz Diyarbakır Pastanesi';
    const options = {
        body: data.body || 'Yeni bir bildiriminiz var!',
        icon: './img/logo.svg',
        badge: './img/logo.svg',
        vibrate: [100, 50, 100],
        data: {
            url: data.url || '/'
        }
    };

    event.waitUntil(
        self.registration.showNotification(title, options)
    );
});

// Notification click handler
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(
        clients.openWindow(event.notification.data.url)
    );
});
