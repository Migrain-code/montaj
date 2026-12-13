/*
 * Yönetim paneli service worker'ı. Kapsam: /admin
 *
 * YALNIZ anlık bildirim gösterir ve tıklanınca ilgili sayfayı açar. Önbellek YOK:
 * panel her zaman sunucudan güncel gelir, eski sürüm takılı kalmaz.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(self.registration.showNotification(data.title || 'Yeni bildirim', {
        body: data.body || '',
        icon: '/images/pwa/icon-192.png',
        badge: '/images/pwa/badge-96.png',
        tag: data.tag || undefined,
        renotify: Boolean(data.tag),
        lang: 'tr',
        data: { url: data.url || '/admin' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Yalnız bu sitenin adresleri açılır.
    let url = new URL((event.notification.data && event.notification.data.url) || '/admin', self.location.origin);
    if (url.origin !== self.location.origin) {
        url = new URL('/admin', self.location.origin);
    }

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of windows) {
            if (client.url.startsWith(self.location.origin + '/admin') && 'focus' in client) {
                await client.focus();
                try {
                    await client.navigate(url.href);
                    return;
                } catch (e) {
                    break;
                }
            }
        }

        await self.clients.openWindow(url.href);
    })());
});
