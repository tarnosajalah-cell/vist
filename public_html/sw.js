const CACHE_NAME = 'vist-cache-v10-100-0';
const SHELL_ASSETS = [
  '/assets/style.css?v=126',
  '/assets/urban-sports.js?v=1',
  '/assets/laundry-hub.js?v=1',
  '/assets/app.js?v=109',
  '/assets/vist-brand-3d.css?v=6',
  '/assets/icon.svg?v=4',
  '/assets/icon-192.png?v=4',
  '/assets/hero-beach.webp',
  '/assets/hero-bedroom.webp',
  '/assets/hero-indonesia.webp',
  '/assets/hero-vist.webp',
  '/assets/studio-vist.webp',
  '/assets/hero-ubud-villa.webp',
  '/assets/hero-homestay-terrace.webp',
  '/assets/hero-apartemen-skyline.webp',
  '/assets/hero-raja-ampat-resort.webp',
  '/assets/sport-padel-jakarta.webp',
  '/assets/laundry-dryclean-studio.webp'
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
  try {
    const uPath = new URL(event.request.url).pathname;
    if (event.request.method !== 'GET' || /^\/(api_interactions|api_bot|api_owner_|track|dashboard|admin|auth|2fa|v-ctrl-|masuk|daftar|keluar)/.test(uPath)) {
      return;
    }
  } catch (_) {}
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin) return;
  if (!url.pathname.startsWith('/assets/')) return;

  event.respondWith(
    caches.match(event.request).then((cached) => cached || fetch(event.request).then((res) => {
      const clone = res.clone();
      caches.open(CACHE_NAME).then((c) => c.put(event.request, clone));
      return res;
    }))
  );
});
