const CACHE = 'ismenos-v2';
const APP_SHELL = ['/app/', '/app/manifest.webmanifest', '/app/icon.svg'];
// Vite puts content-hashed files here, so a cached copy can never be stale.
const HASHED_ASSETS = '/app/assets/';

async function fetchAndCache(event) {
  const response = await fetch(event.request);
  if (response.ok) {
    const copy = response.clone();
    event.waitUntil(caches.open(CACHE).then((cache) => cache.put(event.request, copy)));
  }
  return response;
}

async function cacheFirst(event) {
  return (await caches.match(event.request)) || fetchAndCache(event);
}

async function networkFirst(event) {
  try {
    return await fetchAndCache(event);
  } catch (error) {
    const cached = await caches.match(event.request);
    if (cached) return cached;
    throw error;
  }
}

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(APP_SHELL)));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))),
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/s/')) return;

  event.respondWith(url.pathname.startsWith(HASHED_ASSETS) ? cacheFirst(event) : networkFirst(event));
});

self.addEventListener('push', (event) => {
  let data = {};
  if (event.data) {
    try {
      data = event.data.json();
    } catch {
      data = { body: event.data.text() };
    }
  }
  const title = data.title || 'ISMENOS';

  event.waitUntil(
    self.registration.showNotification(title, {
      body: data.body || '',
      icon: data.icon || '/favicon.ico',
      badge: data.badge || '/favicon.ico',
      tag: data.tag || 'ismenos',
      // Same tag replaces the old message; without this the replacement makes no sound and does not pop up.
      renotify: true,
      data: {
        url: data.url || '/app/',
      },
    }).then(async () => {
      // Lets an open app confirm that a test really arrived.
      const pages = await clients.matchAll({ type: 'window', includeUncontrolled: true });
      pages.forEach((page) => page.postMessage({ type: 'push-shown', tag: data.tag }));
    }),
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = event.notification.data?.url || '/app/';

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      const existing = clientList.find((client) => 'focus' in client && client.url.includes(targetUrl));
      if (existing) {
        return existing.focus();
      }

      return clients.openWindow(targetUrl);
    }),
  );
});
