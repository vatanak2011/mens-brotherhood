/* Brotherhood service worker. It controls /brotherhood/ only.
   Kept on the device: design files, the book, and book pages that were opened. The book is deleted at sign-out.
   Never kept: portal pages, profiles, photos, prayer requests, discussions, sign-in data. */
const SHELL = 'mbap-shell-' + BUILD, READ = 'mbap-read', OFFLINE = BASE + 'offline', BOOK = BASE + 'api/reading', MAX_PAGES = 80;

self.addEventListener('install', e => {
  e.waitUntil(caches.open(SHELL).then(c => c.addAll([OFFLINE].concat(CORE).map(u => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys()
    .then(keys => Promise.all(keys.filter(k => k.startsWith('mbap-shell-') && k !== SHELL).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});

async function keep(name, req, res) { const c = await caches.open(name); await c.put(req, res); return c; }

/* The book: newest from the site, the stored copy without a connection. Refused = signed out = delete it. */
async function reading(req) {
  try {
    const res = await fetch(req);
    if (res.ok) await keep(READ, BOOK, res.clone());
    else if (res.status === 403) await caches.delete(READ);
    return res;
  } catch (err) {
    return (await caches.match(BOOK, { cacheName: READ })) || Response.error();
  }
}
/* A page of a PDF book. Its address changes with the book, so a stored page is never out of date. */
async function page(req, url) {
  const key = BASE + '?mbp=bookpage&b=' + encodeURIComponent(url.searchParams.get('b')) + '&n=' + encodeURIComponent(url.searchParams.get('n'));
  const hit = await caches.match(key, { cacheName: READ });
  if (hit) return hit;
  const res = await fetch(req);
  if (res.ok && (res.headers.get('content-type') || '').startsWith('image/')) {
    const c = await keep(READ, key, res.clone());
    const old = (await c.keys()).filter(r => r.url.includes('bookpage'));
    await Promise.all(old.slice(0, Math.max(0, old.length - MAX_PAGES)).map(r => c.delete(r)));
  }
  return res;
}
async function still(req) { // pictures, fonts, styles and scripts: a changed style or script has a new address
  const hit = await caches.match(req);
  if (hit) return hit;
  const res = await fetch(req);
  if (res.ok) await keep(SHELL, req, res.clone());
  return res;
}
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;
  if (req.mode === 'navigate') {
    if (url.pathname.startsWith(BASE)) e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
    return;
  }
  if (url.pathname === BOOK) return e.respondWith(reading(req));
  if (url.pathname === BASE && url.searchParams.get('mbp') === 'bookpage') return e.respondWith(page(req, url));
  if (/\/plugins\/mens-brotherhood(-command|-pwa)?\//.test(url.pathname) && !url.pathname.includes('/pdf/')) {
    if (/\.(webp|png|jpg|woff2|css|js)$/.test(url.pathname)) return e.respondWith(still(req));
  }
});

/* ---------- Notifications. The push itself is empty; the text is fetched with the man's own sign-in. ---------- */
self.addEventListener('push', e => {
  e.waitUntil((async () => {
    let n = { title: 'បុរសជីវិតថ្មី', body: 'មានដំណឹងថ្មីសម្រាប់អ្នក។', url: BASE, tag: 'news' };
    try { const r = await fetch(BASE + 'api/news', { credentials: 'same-origin', cache: 'no-store' }); if (r.ok) n = await r.json(); } catch (err) {}
    await self.registration.showNotification(n.title, { body: n.body, tag: n.tag, icon: ICON, badge: BADGE, data: n.url });
  })());
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const to = new URL(e.notification.data || BASE, location.origin);
  if (to.origin !== location.origin || !to.pathname.startsWith(BASE)) return;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async list => {
    const win = list.find(w => new URL(w.url).pathname.startsWith(BASE));
    if (win) { try { await win.navigate(to.href); return win.focus(); } catch (err) {} }
    return self.clients.openWindow(to.href);
  }));
});
