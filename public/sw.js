// EasySchool ERP service worker.
//
// This app is data-heavy and constantly changing (fees, attendance, exam
// results, chat) — caching HTML pages or API responses would risk showing
// stale/wrong financial or academic data. So this worker ONLY caches static,
// content-hashed build assets (CSS/JS/fonts/icons) for a faster repeat load,
// and lets every navigation and API call go straight to the network. If the
// network is unreachable for a page navigation, it falls back to a small
// offline notice instead of a browser error page.
const STATIC_CACHE = 'es-static-v1';
const OFFLINE_URL = '/offline.html';

const PRECACHE_URLS = [
    OFFLINE_URL,
    '/icons/icon-192.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key !== STATIC_CACHE).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

function isStaticAsset(url) {
    return url.pathname.startsWith('/build/')
        || url.pathname.startsWith('/icons/')
        || url.pathname.startsWith('/vendor/fontawesome/')
        || url.pathname.startsWith('/fonts/');
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Static, content-hashed build assets: cache-first (they never change
    // under the same filename, so a hit is always safe and instant).
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                const copy = response.clone();
                caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                return response;
            }))
        );
        return;
    }

    // Page navigations: always try the network first (real data, current
    // session/permissions) — only fall back to the offline notice if the
    // network is genuinely unreachable.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    // Everything else (API calls, form posts, uploads): network only, never
    // intercepted — this worker must never serve stale fees/attendance/exam
    // data from a cache.
});

// Renders an incoming push message (sent via NotificationChannels\WebPush
// from a Laravel notification's toWebPush()) as a system notification.
self.addEventListener('push', (event) => {
    if (!event.data) return;

    let payload = {};
    try { payload = event.data.json(); } catch (e) { payload = { title: 'EasySchool ERP', body: event.data.text() }; }

    const title = payload.title || 'EasySchool ERP';
    const options = {
        body: payload.body || '',
        icon: payload.icon || '/icons/icon-192.png',
        badge: '/icons/icon-96.png',
        data: payload.data || {},
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

// Clicking the system notification focuses an already-open tab if one
// matches, otherwise opens the notification's target URL in a new tab.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data && event.notification.data.url;
    if (!url) return;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if (client.url === url && 'focus' in client) return client.focus();
            }
            return self.clients.openWindow(url);
        })
    );
});
