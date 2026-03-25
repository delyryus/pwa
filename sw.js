/**
 * Service Worker - Aureo PWA
 * VERSIÓN: 2.2.0 - Notificaciones en tiempo real (sin cache)
 */

const CACHE_NAME = 'hk-manager-v2.2.0';
const OFFLINE_URL = 'offline.html';

// ============================================
// INSTALL - MINIMAL (solo skipWaiting)
// ============================================
self.addEventListener('install', (event) => {
    console.log('[SW] Instalando v2.1.0...');
    event.waitUntil(
        caches.open(CACHE_NAME).then(() => {
            self.skipWaiting();
            console.log('[SW] Instalación completada, saltando espera');
        })
    );
});

// ============================================
// ACTIVATE
// ============================================
self.addEventListener('activate', (event) => {
    console.log('[SW] Activando...');
    
    event.waitUntil(
        caches.keys()
            .then((cacheNames) => {
                // Eliminar caches viejos
                return Promise.all(
                    cacheNames
                        .filter((name) => name.startsWith('hk-manager-') && name !== CACHE_NAME)
                        .map((name) => {
                            console.log('[SW] Eliminando cache antiguo:', name);
                            return caches.delete(name);
                        })
                );
            })
            .then(() => {
                self.clients.claim();
                console.log('[SW] Activación completada');
            })
    );
});

// ============================================
// FETCH - NETWORK FIRST (sin caching durante install)
// ============================================
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    
    // Solo manejar requests HTTP/HTTPS
    if (!request.url.startsWith('http')) return;
    
    // Solo GET
    if (request.method !== 'GET') return;
    
    // NOTIFICACIONES: Network Only (NUNCA cachear)
    if (url.pathname.includes('/api/get-notifications.php')) {
        event.respondWith(networkOnly(request));
        return;
    }
    
    // API: Network First
    if (url.pathname.includes('/api/')) {
        event.respondWith(networkFirst(request));
        return;
    }
    
    // Estáticos (.css, .js, .png, etc): Cache First
    if (isStaticAsset(url)) {
        event.respondWith(cacheFirstStatic(request));
        return;
    }
    
    // PHP y navegación: Network Only
    if (url.pathname.endsWith('.php') || request.mode === 'navigate') {
        event.respondWith(networkOnly(request));
        return;
    }
    
    // Default: Network First
    event.respondWith(networkFirst(request));
});

// ============================================
// ESTRATEGIAS DE FETCH
// ============================================

async function networkOnly(request) {
    try {
        return await fetch(request);
    } catch (error) {
        console.warn('[SW] Network error:', error);
        
        // Para navegación, devolver offline page si existe
        if (request.mode === 'navigate') {
            try {
                const cached = await caches.match(OFFLINE_URL);
                if (cached) return cached;
            } catch (e) {}
        }
        
        // Devolver error genérico
        return new Response('Offline', { status: 503 });
    }
}

async function networkFirst(request) {
    try {
        const response = await fetch(request);
        
        // Cachear si es OK
        if (response.ok) {
            try {
                const cache = await caches.open(CACHE_NAME);
                cache.put(request, response.clone());
            } catch (e) {
                // Ignorar errores de cache
            }
        }
        
        return response;
    } catch (error) {
        // No hay red, intentar cache
        try {
            const cached = await caches.match(request);
            if (cached) return cached;
        } catch (e) {}
        
        return new Response('Offline', { status: 503 });
    }
}

async function cacheFirstStatic(request) {
    try {
        // Intentar cache primero
        const cached = await caches.match(request);
        if (cached) return cached;
        
        // No en cache, obtener de red
        const response = await fetch(request);
        
        // Cachear si es OK
        if (response.ok) {
            try {
                const cache = await caches.open(CACHE_NAME);
                cache.put(request, response.clone());
            } catch (e) {
                // Ignorar errores de cache
            }
        }
        
        return response;
    } catch (error) {
        console.warn('[SW] Static asset error:', error);
        return new Response('Not found', { status: 404 });
    }
}

function isStaticAsset(url) {
    const staticExts = ['.css', '.js', '.png', '.jpg', '.jpeg', '.gif', '.svg', '.woff', '.woff2', '.ico', '.webp'];
    return staticExts.some(ext => url.pathname.endsWith(ext));
}

// ============================================
// PUSH NOTIFICATIONS
// ============================================

self.addEventListener('push', (event) => {
    console.log('[SW] Push recibido');
    
    event.waitUntil(
        mostrarNotificacion()
    );
});

async function mostrarNotificacion() {
    const defaultData = {
        title: '🔔 Aureo',
        body: 'Tienes una nueva notificación',
        icon: 'assets/icons/icon-192x192.png',
        badge: 'assets/icons/badge-72x72.png',
        url: '/mis_tareas.php'
    };
    
    try {
        // Intentar obtener datos del servidor
        const response = await fetch('api/get_pending_notification.php');
        if (response.ok) {
            const result = await response.json();
            if (result.success && result.notification) {
                Object.assign(defaultData, result.notification);
            }
        }
    } catch (error) {
        console.log('[SW] No se pudo obtener datos de push, usando defaults');
    }
    
    const options = {
        body: defaultData.body,
        icon: defaultData.icon,
        badge: defaultData.badge,
        vibrate: [200, 100, 200],
        tag: 'hk-notification',
        renotify: true,
        requireInteraction: false,
        data: {
            url: defaultData.url
        }
    };
    
    return self.registration.showNotification(defaultData.title, options);
}

// ============================================
// NOTIFICATION CLICK
// ============================================

self.addEventListener('notificationclick', (event) => {
    console.log('[SW] Click en notificación');
    event.notification.close();
    
    const urlToOpen = event.notification.data?.url || '/mis_tareas.php';
    
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then((clientList) => {
                // Buscar ventana existente
                for (const client of clientList) {
                    if ('focus' in client) {
                        client.navigate(urlToOpen);
                        return client.focus();
                    }
                }
                // Abrir nueva ventana si no existe
                if (clients.openWindow) {
                    return clients.openWindow(urlToOpen);
                }
            })
    );
});

// ============================================
// MESSAGES
// ============================================

self.addEventListener('message', (event) => {
    console.log('[SW] Mensaje recibido:', event.data?.action);
    
    if (event.data?.action === 'skipWaiting') {
        self.skipWaiting();
    }
    
    if (event.data?.action === 'clearCache') {
        event.waitUntil(
            caches.delete(CACHE_NAME).then(() => {
                if (event.ports?.[0]) {
                    event.ports[0].postMessage({ success: true });
                }
            })
        );
    }
});

console.log('[SW] Service Worker cargado - Versión:', CACHE_NAME);