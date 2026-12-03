// Retirada de la PWA anterior. No almacena páginas, respuestas ni transacciones.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key.startsWith('sigem-pwa-')).map((key) => caches.delete(key)));
        await self.registration.unregister();
    })());
});
