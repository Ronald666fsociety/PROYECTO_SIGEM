import 'admin-lte/dist/js/adminlte.js';

// Retira únicamente la PWA anterior; Capacitor utiliza la API en línea.
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then((registrations) => {
        for (const registration of registrations) {
            const worker = registration.active || registration.waiting || registration.installing;
            if (worker && new URL(worker.scriptURL).pathname === '/sw.js') registration.unregister();
        }
    }).catch(() => {});
}
if ('caches' in window) {
    caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith('sigem-pwa-')).map((key) => caches.delete(key)))).catch(() => {});
}
