/* Service worker GALSEN 25 : push + cache (jamais les parties ni l'API). Incrémenter CACHE après un changement. */
const CACHE = 'galsen-v2';
const PAGES = ['/local', '/apprendre', '/hors-ligne'];
const IMGS = ['/img/pion-noir.webp', '/img/pion-blanc.webp', '/img/dame-noir.webp', '/img/dame-blanc.webp', '/img/cadre.webp', '/img/icon-192.png', '/img/favicon-32.png'];

self.addEventListener('install', e => {
  e.waitUntil((async () => {
    const c = await caches.open(CACHE);
    const assets = new Set(IMGS);
    for (const p of PAGES) {
      try {
        const res = await fetch(p, {cache: 'reload'});
        if (!res.ok || res.redirected) continue;
        await c.put(p, res.clone());
        const html = await res.text();
        for (const m of html.matchAll(/(?:src|href)="(\/[^"?]+\.(?:js|css))(?:\?[^"]*)?"/g)) assets.add(m[1]);
      } catch {}
    }
    await Promise.all([...assets].map(a => fetch(a, {cache: 'reload'}).then(r => r.ok && c.put(a, r)).catch(() => {})));
  })().then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});

const store = (path, res) => { if (res.ok && !res.redirected) { const c = res.clone(); caches.open(CACHE).then(x => x.put(path, c)); } return res; };
const withTimeout = (p, ms) => Promise.race([p, new Promise((_, no) => setTimeout(() => no(new Error('timeout')), ms))]);

self.addEventListener('fetch', e => {
  const r = e.request;
  if (r.method !== 'GET') return;
  const u = new URL(r.url);
  if (u.origin !== location.origin) return;
  if (/^\/(api|broadcasting|admin|g\/|storage)/.test(u.pathname)) return;

  if (r.mode === 'navigate') {
    if (PAGES.includes(u.pathname)) {
      e.respondWith(withTimeout(fetch(r), 3500).then(res => store(u.pathname, res))
        .catch(() => caches.match(u.pathname).then(hit => hit || caches.match('/hors-ligne'))));
    } else {
      e.respondWith(fetch(r).catch(() => caches.match('/hors-ligne')));
    }
    return;
  }
  if (/^\/(css|js)\//.test(u.pathname)) { // réseau d'abord : jamais de vieille version
    e.respondWith(fetch(r).then(res => store(u.pathname, res)).catch(() => caches.match(u.pathname)));
    return;
  }
  if (/^\/img\//.test(u.pathname)) {
    e.respondWith(caches.match(u.pathname).then(hit => hit || fetch(r).then(res => store(u.pathname, res))));
  }
});

self.addEventListener('push', event => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch { d = {title: 'GALSEN 25', body: event.data ? event.data.text() : ''}; }
  event.waitUntil(self.registration.showNotification(d.title || 'GALSEN 25', {
    body: d.body || '', tag: d.tag || undefined, renotify: !!d.tag, data: {url: d.url || '/'},
  }));
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const url = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href;
  event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(list => {
    for (const c of list) { if (c.url === url && 'focus' in c) return c.focus(); }
    return self.clients.openWindow(url);
  }));
});
