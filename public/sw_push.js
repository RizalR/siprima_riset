// Service worker ST PRIMA khusus Web Push (scope folder public/). Tidak menyimpan cache halaman apa pun.
// Payload dari public/functions/web_push.php: {title, body, url, tag}; url relatif terhadap scope (mis. user/status_permohonan.php?...).
'use strict';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
  const title = typeof data.title === 'string' && data.title ? data.title : 'ST PRIMA';
  const body = typeof data.body === 'string' && data.body ? data.body : 'Ada pembaruan status permohonan Anda.';
  event.waitUntil(self.registration.showNotification(title, {
    body,
    icon: new URL('assets/prima1.png', self.registration.scope).href,
    badge: new URL('assets/prima1.png', self.registration.scope).href,
    tag: typeof data.tag === 'string' ? data.tag : 'st-prima',
    renotify: true,
    data: { url: typeof data.url === 'string' ? data.url : 'user/status_permohonan.php' },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  // Hanya membuka halaman di situs sendiri.
  let target = new URL('user/status_permohonan.php', self.registration.scope);
  try {
    const url = new URL((event.notification.data && event.notification.data.url) || '', self.registration.scope);
    if (url.origin === self.location.origin) target = url;
  } catch (e) { /* pakai halaman status */ }
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((tabs) => {
    for (const tab of tabs) {
      if (new URL(tab.url).origin === target.origin && 'navigate' in tab) {
        return tab.focus().then(() => tab.navigate(target.href));
      }
    }
    return self.clients.openWindow(target.href);
  }));
});
