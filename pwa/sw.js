const CACHE_NAME = 'chep-patient-app-v2';
const APP_SHELL = [
  '/mediconnect360/pwa/index.php',
  '/mediconnect360/pwa/app.css',
  '/mediconnect360/pwa/offline.html',
  '/mediconnect360/pwa/manifest.json',
  '/mediconnect360/pwa/img/icon.svg'
];

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.addAll(APP_SHELL)));
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') {
    return;
  }

  event.respondWith(
    fetch(event.request)
      .then(response => {
        const copy = response.clone();
        caches.open(CACHE_NAME).then(cache => cache.put(event.request, copy));
        return response;
      })
      .catch(async () => {
        const cached = await caches.match(event.request);
        if (cached) {
          return cached;
        }

        if (event.request.mode === 'navigate') {
          return caches.match('/mediconnect360/pwa/offline.html');
        }

        throw new Error('Network unavailable');
      })
  );
});
