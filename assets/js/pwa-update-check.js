/**
 * pwa-update-check.js
 * Verifica actualizaciones del PWA y fuerza reinstalación si hay cambios
 */

if ('serviceWorker' in navigator) {
    // Factor de destrucción agresivo
    navigator.serviceWorker.getRegistrations().then(registrations => {
        registrations.forEach(registration => {
            // Actualizar el registro de inmediato
            registration.update();
            
            // Desregistrar y re-registrar para forzar nuevo cache
            registration.unregister().then(() => {
                console.log('Service Worker desregistrado para actualización');
                // Re-registrar después de un pequeño delay
                setTimeout(() => {
                    navigator.serviceWorker.register('assets/js/sw.js', { scope: '/' })
                        .then(reg => console.log('Service Worker re-registrado:', reg))
                        .catch(err => console.error('Error re-registrando SW:', err));
                }, 500);
            });
        });
    });

    // También escuchar por contrroller change (cuando el SW se actualiza)
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        console.log('Service Worker actualizado - recargando página');
        // Forzar recarga desde el servidor (no desde cache)
        window.location.reload(true);
    });
}

// Limpiar algunos caches problemáticos si existen
if ('caches' in window) {
    caches.keys().then(cacheNames => {
        cacheNames.forEach(cacheName => {
            if (cacheName.includes('hk-manager-v1.0') || cacheName.includes('hk-manager-v1.1')) {
                caches.delete(cacheName).then(() => {
                    console.log('Cache antiguo eliminado:', cacheName);
                });
            }
        });
    });
}
