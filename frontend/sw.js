/* ============================================================
   SERVICE WORKER - Poissonnerie Pro PWA
   Cache statique + stratégie network-first pour l'API
   ============================================================ */

const CACHE_NAME = 'pp-cache-v1';
const STATIC_ASSETS = [
  '/',
  '/index.html',
  '/app.html',
];

/* Installation : mise en cache des assets statiques */
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll(STATIC_ASSETS);
    })
  );
  self.skipWaiting();
});

/* Activation : suppression des anciens caches */
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames
          .filter((name) => name !== CACHE_NAME)
          .map((name) => caches.delete(name))
      );
    })
  );
  self.clients.claim();
});

/* Interception des requêtes */
self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);

  // Les appels API utilisent network-first (pas de cache)
  if (url.pathname.startsWith('/api/')) {
    event.respondWith(
      fetch(event.request).catch(() => {
        return new Response(
          JSON.stringify({ error: 'Hors ligne – données non disponibles' }),
          { headers: { 'Content-Type': 'application/json' } }
        );
      })
    );
    return;
  }

  // Stratégie cache-first pour les assets statiques
  event.respondWith(
    caches.match(event.request).then((cached) => {
      return cached || fetch(event.request).then((response) => {
        // Mettre en cache les nouvelles ressources statiques
        if (response.status === 200) {
          const clone = response.clone();
          caches.open(CACHE_NAME).then((cache) => cache.put(event.request, clone));
        }
        return response;
      });
    })
  );
});
