/*
 * Floor Manager mobile app service worker.
 *
 * Only handles push notifications: shows them, and opens the right page when one
 * is tapped. There is deliberately no fetch handler, so pages are never served
 * from a cache and every request goes to the server as normal.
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

    const title = data.title || 'Floor Manager';
    const options = {
        body: data.body || '',
        icon: '/pwa/icon-192.png',
        badge: '/pwa/icon-192.png',
        data: { url: data.url || '/m' },
    };
    if (data.tag) {
        // Same tag replaces the earlier notification (e.g. several texts in one conversation)
        options.tag = data.tag;
        options.renotify = true;
    }

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/m', self.location.origin).href;

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        // Reuse an open app window if there is one
        for (const client of windows) {
            if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                await client.focus();
                if ('navigate' in client) {
                    try { await client.navigate(target); } catch (e) { /* not controlled yet */ }
                }
                return;
            }
        }

        if (self.clients.openWindow) {
            await self.clients.openWindow(target);
        }
    })());
});
