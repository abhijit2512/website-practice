/* DigitTech Portal service worker: lets the portal install like an app.
   Pages always come fresh from the server (your data is never stored on the phone);
   only the design files are cached, plus a small "you're offline" page. */
const CACHE = 'dt-portal-v1';
const STATIC = ['offline.html', 'assets/portal.css', 'assets/icon-192.png', '../assets/css/style.css', '../assets/img/logo-light.png'];

self.addEventListener('install', (ev) => {
  ev.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (ev) => {
  ev.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (ev) => {
  const req = ev.request;
  if (req.method !== 'GET') return;
  if (req.mode === 'navigate') {
    ev.respondWith(fetch(req).catch(() => caches.match(new URL('offline.html', self.registration.scope).href)));
    return;
  }
  const url = new URL(req.url);
  if (url.origin === location.origin && /\.(css|png|jpg|svg|woff2?)$/.test(url.pathname)) {
    ev.respondWith(caches.match(req).then((hit) => {
      const net = fetch(req).then((res) => { if (res.ok) caches.open(CACHE).then((c) => c.put(req, res.clone())); return res; });
      return hit || net;
    }));
  }
});
