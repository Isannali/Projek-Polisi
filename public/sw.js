// Service worker SENLERT: menerima Web Push supaya notifikasi muncul walau tab di latar atau ditutup.
// Suara notifikasi sistem ditentukan peramban/OS; nada SENLERT diputar oleh tab yang masih terbuka.

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) {}

  event.waitUntil((async () => {
    // Tab SENLERT yang masih terbuka (termasuk di latar) memutar nada panjang dan memperbarui badge.
    const tab = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    tab.forEach((klien) => klien.postMessage({ jenis: 'senlert-notifikasi', id: data.id || null }));

    await self.registration.showNotification(data.judul || 'Notifikasi SAS', {
      body: data.pesan || '',
      tag: data.id || 'senlert',
      renotify: true,
      requireInteraction: true,
      icon: '/assets/img/logo-emblem.png',
      badge: '/assets/img/logo-emblem.png',
      vibrate: [500, 200, 500, 200, 900],
      data: { url: data.url || '/notifikasi' },
    });
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const tujuan = new URL((event.notification.data && event.notification.data.url) || '/notifikasi', self.location.origin).href;

  event.waitUntil((async () => {
    const tab = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const ada = tab.find((klien) => klien.url.startsWith(self.location.origin));
    if (ada) {
      await ada.focus();
      if ('navigate' in ada) return ada.navigate(tujuan);
      return undefined;
    }
    return self.clients.openWindow(tujuan);
  })());
});
