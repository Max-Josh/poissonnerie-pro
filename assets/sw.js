// ============================================================
//  assets/sw.js — Service Worker (PWA)
//  Permet l'installation sur mobile et le mode hors-ligne
// ============================================================

const CACHE_NAME     = 'poissonnerie-pro-v3';
const STATIC_ASSETS  = [
    '/poissonnerie/',
    '/poissonnerie/views/dashboard.php',
    '/poissonnerie/views/login.php',
    '/poissonnerie/assets/css/app.css',
    '/poissonnerie/assets/js/app.js',
    // CDN fallback local
    '/poissonnerie/assets/js/chart.min.js',
];

// ---- Installation ----
self.addEventListener('install', evt => {
    evt.waitUntil(
        caches.open(CACHE_NAME).then(cache =>
            cache.addAll(STATIC_ASSETS).catch(() => {})
        )
    );
    self.skipWaiting();
});

// ---- Activation (nettoyage ancien cache) ----
self.addEventListener('activate', evt => {
    evt.waitUntil(
        caches.keys().then(keys =>
            Promise.all(keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k)))
        )
    );
    self.clients.claim();
});

// ---- Fetch — stratégie Network-first avec fallback cache ----
self.addEventListener('fetch', evt => {
    const url = new URL(evt.request.url);

    // Les appels API ne sont jamais mis en cache
    if (url.pathname.includes('/api/')) {
        evt.respondWith(
            fetch(evt.request).catch(() =>
                new Response(JSON.stringify({
                    success: false,
                    message: 'Vous êtes hors ligne. Reconnectez-vous pour accéder aux données.'
                }), { headers: { 'Content-Type': 'application/json' } })
            )
        );
        return;
    }

    // Pages et assets : Network-first, cache en fallback
    evt.respondWith(
        fetch(evt.request)
            .then(res => {
                if (res.ok) {
                    const clone = res.clone();
                    caches.open(CACHE_NAME).then(cache => cache.put(evt.request, clone));
                }
                return res;
            })
            .catch(() => caches.match(evt.request))
    );
});

// ---- Notifications push ----
self.addEventListener('push', evt => {
    if (!evt.data) return;
    const data = evt.data.json();
    evt.waitUntil(
        self.registration.showNotification(data.title || 'Poissonnerie Pro', {
            body   : data.message || '',
            icon   : '/poissonnerie/assets/icons/icon-192.png',
            badge  : '/poissonnerie/assets/icons/badge-72.png',
            tag    : data.tag || 'poissonnerie',
            data   : data,
            actions: data.actions || [],
        })
    );
});

// ---- Clic sur notification ----
self.addEventListener('notificationclick', evt => {
    evt.notification.close();
    const url = evt.notification.data?.url || '/poissonnerie/views/dashboard.php';
    evt.waitUntil(
        clients.matchAll({ type: 'window' }).then(wins => {
            const existing = wins.find(w => w.url.includes('/poissonnerie/'));
            if (existing) { existing.focus(); existing.navigate(url); }
            else clients.openWindow(url);
        })
    );
});
