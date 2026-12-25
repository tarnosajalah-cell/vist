const CACHE_NAME = 'vist-shell-v7';
const SHELL_ASSETS = [
  '/',
  '/assets/style.css?v=7',
  '/assets/app.js?v=7',
  '/assets/hero-indonesia.webp',
  '/assets/hero-vist.webp',
  '/assets/studio-vist.webp'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(SHELL_ASSETS)).catch(() => {})
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin) return;
  if (url.pathname.startsWith('/dashboard') || url.pathname.startsWith('/panel-admin') || url.pathname.startsWith('/masuk') || url.pathname.startsWith('/daftar') || url.pathname.startsWith('/auth')) return;

  if (url.pathname.startsWith('/assets/')) {
    event.respondWith(
      caches.match(event.request).then((cached) => cached || fetch(event.request).then((res) => {
        const clone = res.clone();
        caches.open(CACHE_NAME).then((c) => c.put(event.request, clone));
        return res;
      }))
    );
    return;
  }

  event.respondWith(
    fetch(event.request).catch(() => caches.match(event.request))
  );
});
