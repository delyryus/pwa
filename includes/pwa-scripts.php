<?php
/**
 * includes/pwa-scripts.php
 * Scripts necesarios para PWA
 * Incluir este archivo antes del cierre </body> de todas las páginas
 * 
 * Uso: <?php include __DIR__ . '/includes/pwa-scripts.php'; ?>
 */

// Nota: Todos los paths deben ser relativos al documento HTML para portabilidad
// entre diferentes carpetas de instalación (hotel1, hotel2, etc)
?>
    <!-- PWA Scripts -->
    <script>
    // Definir PWA globalmente antes de cargar el script externo
    window.PWA = window.PWA || {
        config: { basePath: '/' },
        init: function() { console.log('[PWA] Inicializando...'); },
        isOnline: function() { return navigator.onLine; },
        isInstalled: function() { 
            return window.matchMedia('(display-mode: standalone)').matches; 
        },
        showToast: function(msg, type) {
            console.log('[PWA Toast]', type, msg);
        },
        saveForSync: function() { return Promise.resolve(); },
        clearCache: function() { return Promise.resolve(); }
    };
    </script>
    <script src="assets/js/pwa-init.js?v=<?php echo time(); ?>" onerror="console.warn('[PWA] No se pudo cargar pwa-init.js, usando fallback')"></script>
    
    <script>
    // Manejar acciones offline para formularios
    document.addEventListener('submit', async function(e) {
        if (!navigator.onLine) {
            e.preventDefault();
            
            const form = e.target;
            const formData = new FormData(form);
            const data = Object.fromEntries(formData.entries());
            
            // Determinar el tipo de acción
            let syncType = 'sync-tasks';
            if (form.action.includes('inspeccion')) {
                syncType = 'sync-inspections';
            }
            
            try {
                // Guardar en IndexedDB para sincronizar después
                await PWA.saveForSync('pending-task-updates', {
                    url: form.action,
                    method: form.method || 'POST',
                    data: data
                });
                
                // Programar sincronización
                if ('serviceWorker' in navigator && 'sync' in window.ServiceWorkerRegistration.prototype) {
                    const registration = await navigator.serviceWorker.ready;
                    await registration.sync.register(syncType);
                }
                
                // Notificar al usuario
                if (typeof showToast === 'function') {
                    showToast('Guardado localmente. Se sincronizará cuando vuelva la conexión.', 'info');
                } else {
                    alert('Sin conexión. Los datos se guardarán y sincronizarán automáticamente.');
                }
                
            } catch (error) {
                console.error('Error guardando offline:', error);
                alert('Error al guardar los datos offline.');
            }
        }
    });
    
    // Interceptar fetch para manejar offline en APIs
    const originalFetch = window.fetch;
    window.fetch = async function(...args) {
        try {
            const response = await originalFetch.apply(this, args);
            return response;
        } catch (error) {
            // Si es una petición de API y estamos offline
            if (!navigator.onLine && args[0] && typeof args[0] === 'string' && args[0].includes('/api/')) {
                console.log('[PWA] Fetch offline interceptado:', args[0]);
                
                // Intentar obtener del cache
                const cache = await caches.open('hk-manager-v1.0.0');
                const cachedResponse = await cache.match(args[0]);
                
                if (cachedResponse) {
                    console.log('[PWA] Devolviendo respuesta cacheada');
                    return cachedResponse;
                }
                
                // Devolver respuesta de error
                return new Response(JSON.stringify({
                    success: false,
                    error: 'Sin conexión',
                    offline: true
                }), {
                    status: 503,
                    headers: { 'Content-Type': 'application/json' }
                });
            }
            
            throw error;
        }
    };
    
    // Detectar instalación desde el navegador
    if ('getInstalledRelatedApps' in navigator) {
        navigator.getInstalledRelatedApps().then(apps => {
            if (apps.length > 0) {
                console.log('[PWA] App ya instalada');
            }
        });
    }
    </script>