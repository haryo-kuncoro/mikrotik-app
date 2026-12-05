/* Service worker MikroTik Monitor.
 * Prinsip keamanan: HANYA aset statis (/assets/) yang disimpan di cache.
 * Halaman HTML, JSON/AJAX, dan semua request non-GET selalu lewat jaringan — data monitoring tidak pernah di-cache.
 * Saat offline, halaman navigasi diganti halaman offline.html. */
const VERSION = 'mtm-v1.7.0';
const STATIC_CACHE = VERSION + '-static';
const SCOPE_URL = new URL(self.registration.scope);
const OFFLINE_URL = new URL('offline.html', SCOPE_URL).toString();
const PRECACHE = [OFFLINE_URL, new URL('assets/icons/icon-192.png', SCOPE_URL).toString(), new URL('assets/icons/logo.svg', SCOPE_URL).toString()];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC_CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('mtm-') && k !== STATIC_CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (!url.pathname.startsWith(SCOPE_URL.pathname)) return;

  // Aset statis: cache-first (nama berversi lewat ?v=mtime sehingga aman)
  if (url.pathname.startsWith(SCOPE_URL.pathname + 'assets/')) {
    event.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        if (res.ok && res.type === 'basic') {
          const copy = res.clone();
          caches.open(STATIC_CACHE).then((c) => c.put(req, copy));
        }
        return res;
      }))
    );
    return;
  }

  // Navigasi halaman: jaringan dulu; jika gagal tampilkan halaman offline
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(OFFLINE_URL)));
  }
  // Lainnya (AJAX/JSON/cron/unduhan): tidak disentuh service worker
});
