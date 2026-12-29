// The read/write transaction serializes competing deliveries, including after worker restarts.
function claim(id, expiresAt) {
    return new Promise((resolve, reject) => {
        const open = indexedDB.open('car-coop-push', 1);
        open.onupgradeneeded = () => open.result.createObjectStore('seen').createIndex('expires', 'expiresAt');
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
            const db = open.result;
            const tx = db.transaction('seen', 'readwrite');
            const seen = tx.objectStore('seen');
            const old = seen.index('expires').openCursor(IDBKeyRange.upperBound(Date.now() / 1000));
            old.onsuccess = () => {
                const cursor = old.result;
                if (cursor) {
                    cursor.delete();
                    cursor.continue();
                }
            };
            let fresh = false;
            const check = seen.get(id);
            check.onsuccess = () => {
                if (!check.result) {
                    seen.add({expiresAt}, id);
                    fresh = true;
                }
            };
            tx.oncomplete = () => { db.close(); resolve(fresh); };
            tx.onabort = () => { db.close(); reject(tx.error); };
        };
    });
}

self.addEventListener('push', event => {
    event.waitUntil((async () => {
        const data = event.data?.json();
        if (!data || !/^[a-f0-9]{32}$/.test(data.id) || !Number.isSafeInteger(data.expiresAt)
            || Date.now() >= data.expiresAt * 1000 || !await claim(data.id, data.expiresAt)
            || Date.now() >= data.expiresAt * 1000) return;
        await self.registration.showNotification(data.title, {
            body: data.body, tag: data.id, data: data.target,
        });
    })());
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const {screen, carId} = event.notification.data || {};
    const path = Number.isSafeInteger(carId) && ['calendar', 'booking', 'members', 'pricing', 'board'].includes(screen)
        ? 'admin/push/open/' + carId + '/' + screen : 'admin/car/show';
    event.waitUntil(self.clients.openWindow(new URL(path, self.registration.scope).href));
});
