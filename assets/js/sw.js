/**
 * Service Worker - Aureo PWA
 * Maneja cache offline, sincronización en background y notificaciones push
 */

const CACHE_NAME = 'hk-manager-v1.4.0';
const OFFLINE_URL = '/offline.html';

// Archivos esenciales para cache (App Shell)
const STATIC_CACHE = [
    '/',
    '/index.php',
    '/login.php',
    '/mis_tareas.php',
    '/offline.html',
    '/manifest.json',
    '/assets/css/app.css',
    '/assets/js/app.js',
    '/assets/icons/icon-192x192.png',
    '/assets/icons/icon-512x512.png',
    'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/webfonts/fa-solid-900.woff2'
];

// URLs de API que queremos cachear con estrategia network-first
const API_CACHE_URLS = [
    '/api/asignaciones.php',
    '/api/camaristas.php',
    '/api/fetch_data.php'
];

// ============================================
// INSTALL - Cachear archivos estáticos
// ============================================
self.addEventListener('install', (event) => {
    console.log('[SW] Instalando Service Worker...');
    
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => {
                console.log('[SW] Cacheando App Shell');
                return cache.addAll(STATIC_CACHE);
            })
            .then(() => {
                // Activar inmediatamente sin esperar
                return self.skipWaiting();
            })
            .catch((err) => {
                console.error('[SW] Error en instalación:', err);
            })
    );
});

// ============================================
// ACTIVATE - Limpiar caches antiguos
// ============================================
self.addEventListener('activate', (event) => {
    console.log('[SW] Activando Service Worker...');
    
    event.waitUntil(
        caches.keys()
            .then((cacheNames) => {
                return Promise.all(
                    cacheNames
                        .filter((name) => name !== CACHE_NAME)
                        .map((name) => {
                            console.log('[SW] Eliminando cache antiguo:', name);
                            return caches.delete(name);
                        })
                );
            })
            .then(() => {
                // Tomar control de todas las páginas inmediatamente
                return self.clients.claim();
            })
    );
});

// ============================================
// FETCH - Estrategias de cache
// ============================================
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    
    // Solo manejar requests HTTP/HTTPS
    if (!request.url.startsWith('http')) return;
    
    // Ignorar requests de extensiones de Chrome
    if (url.origin.includes('chrome-extension')) return;
    
    // ---- API Requests: Network First ----
    if (isApiRequest(url)) {
        event.respondWith(networkFirst(request));
        return;
    }
    
    // ---- Archivos estáticos: Cache First ----
    if (isStaticAsset(url)) {
        event.respondWith(cacheFirst(request));
        return;
    }
    
    // ---- Páginas PHP: Stale While Revalidate ----
    if (url.pathname.endsWith('.php')) {
        event.respondWith(staleWhileRevalidate(request));
        return;
    }
    
    // ---- Por defecto: Network First ----
    event.respondWith(networkFirst(request));
});

// ============================================
// ESTRATEGIAS DE CACHE
// ============================================

/**
 * Cache First - Ideal para archivos estáticos
 */
async function cacheFirst(request) {
    const cached = await caches.match(request);
    if (cached) {
        return cached;
    }
    
    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, response.clone());
        }
        return response;
    } catch (error) {
        return caches.match(OFFLINE_URL);
    }
}

/**
 * Network First - Ideal para API y datos dinámicos
 */
async function networkFirst(request) {
    try {
        const response = await fetch(request);
        
        // Cachear respuestas exitosas de API
        if (response.ok && request.method === 'GET') {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, response.clone());
        }
        
        return response;
    } catch (error) {
        // Intentar devolver del cache
        const cached = await caches.match(request);
        if (cached) {
            return cached;
        }
        
        // Si es navegación, mostrar página offline
        if (request.mode === 'navigate') {
            return caches.match(OFFLINE_URL);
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
}

/**
 * Stale While Revalidate - Devuelve cache mientras actualiza
 */
async function staleWhileRevalidate(request) {
    const cache = await caches.open(CACHE_NAME);
    const cached = await cache.match(request);
    
    const fetchPromise = fetch(request)
        .then((response) => {
            if (response.ok) {
                cache.put(request, response.clone());
            }
            return response;
        })
        .catch(() => cached);
    
    return cached || fetchPromise;
}

// ============================================
// HELPERS
// ============================================

function isApiRequest(url) {
    return url.pathname.startsWith('/api/') || 
           API_CACHE_URLS.some(apiUrl => url.pathname.includes(apiUrl));
}

function isStaticAsset(url) {
    const staticExtensions = ['.css', '.js', '.png', '.jpg', '.jpeg', '.gif', '.svg', '.woff', '.woff2', '.ttf'];
    return staticExtensions.some(ext => url.pathname.endsWith(ext));
}

// ============================================
// BACKGROUND SYNC - Sincronizar datos offline
// ============================================
self.addEventListener('sync', (event) => {
    console.log('[SW] Background Sync:', event.tag);
    
    if (event.tag === 'sync-tasks') {
        event.waitUntil(syncPendingTasks());
    }
    
    if (event.tag === 'sync-inspections') {
        event.waitUntil(syncPendingInspections());
    }
});

async function syncPendingTasks() {
    try {
        // Obtener tareas pendientes de IndexedDB
        const pendingTasks = await getPendingFromIndexedDB('pending-task-updates');
        
        for (const task of pendingTasks) {
            try {
                const response = await fetch('/api/asignaciones.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(task)
                });
                
                if (response.ok) {
                    await removeFromIndexedDB('pending-task-updates', task.id);
                    console.log('[SW] Tarea sincronizada:', task.id);
                }
            } catch (err) {
                console.error('[SW] Error sincronizando tarea:', err);
            }
        }
    } catch (err) {
        console.error('[SW] Error en syncPendingTasks:', err);
    }
}

async function syncPendingInspections() {
    // Similar a syncPendingTasks pero para inspecciones
    console.log('[SW] Sincronizando inspecciones pendientes...');
}

// ============================================
// PUSH NOTIFICATIONS
// ============================================
self.addEventListener('push', (event) => {
    console.log('[SW] Push recibido');
    
    let data = {
        title: 'Aureo',
        body: 'Nueva notificación',
        icon: '/assets/icons/icon-192x192.png',
        badge: '/assets/icons/badge-72x72.png'
    };
    
    if (event.data) {
        try {
            data = { ...data, ...event.data.json() };
        } catch (e) {
            data.body = event.data.text();
        }
    }
    
    const options = {
        body: data.body,
        icon: data.icon,
        badge: data.badge,
        vibrate: [100, 50, 100],
        data: data.data || {},
        actions: data.actions || [
            { action: 'open', title: 'Abrir' },
            { action: 'close', title: 'Cerrar' }
        ],
        requireInteraction: data.requireInteraction || false
    };
    
    event.waitUntil(
        self.registration.showNotification(data.title, options)
    );
});

self.addEventListener('notificationclick', (event) => {
    console.log('[SW] Click en notificación:', event.action);
    
    event.notification.close();
    
    if (event.action === 'close') return;
    
    // Abrir o enfocar la app
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then((clientList) => {
                // Si ya hay una ventana abierta, enfocarla
                for (const client of clientList) {
                    if (client.url.includes(self.location.origin) && 'focus' in client) {
                        return client.focus();
                    }
                }
                // Si no, abrir una nueva
                if (clients.openWindow) {
                    const url = event.notification.data?.url || '/';
                    return clients.openWindow(url);
                }
            })
    );
});

// ============================================
// INDEXEDDB HELPERS (para sync offline)
// ============================================
function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('hk-manager-offline', 1);
        
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
        
        request.onupgradeneeded = (event) => {
            const db = event.target.result;
            
            if (!db.objectStoreNames.contains('pending-task-updates')) {
                db.createObjectStore('pending-task-updates', { keyPath: 'id', autoIncrement: true });
            }
            
            if (!db.objectStoreNames.contains('pending-inspections')) {
                db.createObjectStore('pending-inspections', { keyPath: 'id', autoIncrement: true });
            }
        };
    });
}

async function getPendingFromIndexedDB(storeName) {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(storeName, 'readonly');
        const store = transaction.objectStore(storeName);
        const request = store.getAll();
        
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function removeFromIndexedDB(storeName, id) {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(storeName, 'readwrite');
        const store = transaction.objectStore(storeName);
        const request = store.delete(id);
        
        request.onsuccess = () => resolve();
        request.onerror = () => reject(request.error);
    });
}

// ============================================
// MENSAJE DESDE LA APP
// ============================================
self.addEventListener('message', (event) => {
    console.log('[SW] Mensaje recibido:', event.data);
    
    if (event.data.action === 'skipWaiting') {
        self.skipWaiting();
    }
    
    if (event.data.action === 'clearCache') {
        caches.delete(CACHE_NAME).then(() => {
            console.log('[SW] Cache limpiado');
            event.ports[0].postMessage({ success: true });
        });
    }
});

console.log('[SW] Service Worker cargado');