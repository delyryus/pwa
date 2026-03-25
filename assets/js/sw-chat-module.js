/**
 * sw-chat-module.js
 * Módulo para Service Worker que maneja sincronización de chats
 * Debe ser importado en sw.js
 */

// URLs de API de chat para cachear
const CHAT_API_URLS = [
    'api/chat/conversaciones.php',
    'api/chat/mensajes.php',
    'api/chat/usuarios.php'
];

/**
 * Background Sync para chats
 * Cuando el cliente está offline, encola los mensajes para sincronización
 */
self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-chat-messages') {
        event.waitUntil(syncChatMessages());
    }
});

async function syncChatMessages() {
    try {
        const db = await openChatDB();
        const pending = await getPendingMessages(db);

        for (const message of pending) {
            try {
                const response = await fetch('api/chat/enviar.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(message)
                });

                if (response.ok) {
                    await markMessageSynced(db, message.id);
                }
            } catch (error) {
                console.error('[SW] Error sincronizando mensaje:', error);
            }
        }
    } catch (error) {
        console.error('[SW] Error en sync de chats:', error);
    }
}

/**
 * Periodic Background Sync para chats
 * Sincroniza conversaciones periódicamente
 */
self.addEventListener('periodicsync', (event) => {
    if (event.tag === 'sync-chats') {
        event.waitUntil(syncChats());
    }
});

async function syncChats() {
    try {
        const response = await fetch('api/chat/conversaciones.php');
        const data = await response.json();

        if (data.success) {
            // Notificar a los clientes sobre nuevos mensajes
            const clients = await self.clients.matchAll();
            clients.forEach(client => {
                client.postMessage({
                    type: 'CHAT_UPDATE',
                    conversaciones: data.conversaciones,
                    timestamp: Date.now()
                });
            });

            // Mostrar notificación si hay mensajes sin leer
            if (data.estadisticas.mensajes_sin_leer > 0) {
                await self.registration.showNotification('Nuevos mensajes', {
                    body: `Tienes ${data.estadisticas.mensajes_sin_leer} mensaje(s) sin leer`,
                    icon: 'assets/icons/icon-192x192.png',
                    tag: 'chat-notification',
                    badge: 'assets/icons/badge-72x72.png',
                    actions: [
                        {
                            action: 'open-chats',
                            title: 'Abrir chats'
                        }
                    ]
                });
            }
        }
    } catch (error) {
        console.error('[SW] Error sincronizando chats:', error);
    }
}

/**
 * Push Notifications para chats
 */
self.addEventListener('push', (event) => {
    if (event.data) {
        const data = event.data.json();

        if (data.type === 'chat_message') {
            const options = {
                body: data.preview || 'Nuevo mensaje',
                icon: 'assets/icons/icon-192x192.png',
                badge: 'assets/icons/badge-72x72.png',
                tag: 'chat-' + data.conversacion_id,
                data: {
                    conversacion_id: data.conversacion_id,
                    url: 'chats.php'
                },
                actions: [
                    {
                        action: 'open',
                        title: 'Abrir',
                        icon: 'assets/icons/icon-open.png'
                    }
                ]
            };

            event.waitUntil(
                self.registration.showNotification(data.from || 'Nuevo mensaje', options)
            );
        }
    }
});

/**
 * Manejar clicks en notificaciones de chat
 */
self.addEventListener('notificationclick', (event) => {
    if (event.notification.tag.startsWith('chat-')) {
        event.notification.close();

        const data = event.notification.data;
        const url = data.url + '?conversacion=' + data.conversacion_id;

        event.waitUntil(
            clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
                // Buscar ventana ya abierta
                for (let i = 0; i < clientList.length; i++) {
                    const client = clientList[i];
                    if (client.url === url && 'focus' in client) {
                        return client.focus();
                    }
                }
                // Abrir nueva ventana si no hay abierta
                if (clients.openWindow) {
                    return clients.openWindow(url);
                }
            })
        );
    }
});

/**
 * Message Handler - Comunicación entre SW y cliente
 */
self.addEventListener('message', (event) => {
    const { type, data } = event.data;

    switch (type) {
        case 'QUEUE_MESSAGE':
            queueMessage(data);
            break;
        case 'SYNC_CHATS':
            event.waitUntil(syncChats());
            break;
        case 'CLEAR_CACHE':
            event.waitUntil(clearChatCache());
            break;
    }
});

/**
 * Utilidades de IndexedDB para almacenar mensajes pendientes
 */
function openChatDB() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('ChatDB', 1);

        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);

        request.onupgradeneeded = (event) => {
            const db = event.target.result;
            if (!db.objectStoreNames.contains('pending_messages')) {
                db.createObjectStore('pending_messages', { keyPath: 'id', autoIncrement: true });
            }
        };
    });
}

function getPendingMessages(db) {
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(['pending_messages'], 'readonly');
        const store = transaction.objectStore('pending_messages');
        const request = store.getAll();

        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
    });
}

function addPendingMessage(db, message) {
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(['pending_messages'], 'readwrite');
        const store = transaction.objectStore('pending_messages');
        const request = store.add(message);

        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
    });
}

function markMessageSynced(db, messageId) {
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(['pending_messages'], 'readwrite');
        const store = transaction.objectStore('pending_messages');
        const request = store.delete(messageId);

        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve();
    });
}

function queueMessage(message) {
    openChatDB().then(db => {
        addPendingMessage(db, message).then(() => {
            // Intentar sincronizar inmediatamente si estamos online
            if (navigator.onLine) {
                syncChatMessages();
            }
        });
    });
}

function clearChatCache() {
    return caches.delete('chat-cache');
}

/**
 * Agregar URLs de chat al caché durante install
 */
self.addEventListener('install', (event) => {
    // Las URLs de chat se cachean bajo demanda (network-first)
});

/**
 * Estrategia Network-First para APIs de chat
 */
function isChatAPI(url) {
    return CHAT_API_URLS.some(api => url.includes(api));
}
