/**
 * chat-sync.js - Sincronización de chats para PWA
 * Maneja polling y sincronización de mensajes cuando está offline
 */

class ChatSync {
    constructor() {
        this.isOnline = navigator.onLine;
        this.pendingMessages = [];
        this.lastSyncTime = Date.now();
        this.syncInterval = 3000; // 3 segundos
        this.init();
    }

    init() {
        // Detectar cambios de conexión
        window.addEventListener('online', () => this.handleOnline());
        window.addEventListener('offline', () => this.handleOffline());

        // Iniciar sincronización
        this.startSync();

        // Recuperar mensajes pendientes del localStorage
        this.loadPendingMessages();
    }

    /**
     * Sincronizar conversaciones y mensajes
     */
    async sync() {
        if (!this.isOnline) return;

        try {
            // Sincronizar conversaciones
            const conversaciones = await this.syncConversations();

            // Sincronizar mensajes pendientes
            await this.syncPendingMessages();

            // Enviar actualización al cliente
            this.notifyClients({
                type: 'SYNC_COMPLETE',
                conversaciones,
                timestamp: Date.now()
            });

            this.lastSyncTime = Date.now();
        } catch (error) {
            console.error('[ChatSync] Error en sincronización:', error);
        }
    }

    /**
     * Sincronizar conversaciones
     */
    async syncConversations() {
        try {
            const response = await fetch('api/chat/conversaciones.php');
            const data = await response.json();

            if (data.success) {
                // Cachear respuesta
                this.cacheConversaciones(data.conversaciones);
                return data.conversaciones;
            }
        } catch (error) {
            console.error('[ChatSync] Error sincronizando conversaciones:', error);
            return this.getCachedConversaciones();
        }
    }

    /**
     * Sincronizar mensajes pendientes offline
     */
    async syncPendingMessages() {
        if (this.pendingMessages.length === 0) return;

        const toSync = [...this.pendingMessages];
        const successful = [];

        for (const message of toSync) {
            try {
                const response = await fetch('api/chat/enviar.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(message)
                });

                if (response.ok) {
                    successful.push(message);
                }
            } catch (error) {
                console.error('[ChatSync] Error sincronizando mensaje:', error);
            }
        }

        // Remover mensajes sincronizados
        this.pendingMessages = this.pendingMessages.filter(
            m => !successful.includes(m)
        );
        this.savePendingMessages();

        // Notificar
        if (successful.length > 0) {
            this.notifyClients({
                type: 'PENDING_MESSAGES_SYNCED',
                count: successful.length
            });
        }
    }

    /**
     * Agregar mensaje pendiente (cuando está offline)
     */
    addPendingMessage(conversacion_id, contenido) {
        const message = {
            conversacion_id,
            contenido,
            timestamp: Date.now(),
            synced: false
        };

        this.pendingMessages.push(message);
        this.savePendingMessages();

        // Notificar al cliente
        this.notifyClients({
            type: 'MESSAGE_QUEUED',
            message
        });

        return message;
    }

    /**
     * Guardar mensajes pendientes en localStorage
     */
    savePendingMessages() {
        if ('localStorage' in window) {
            localStorage.setItem(
                'chat_pending_messages',
                JSON.stringify(this.pendingMessages)
            );
        }
    }

    /**
     * Cargar mensajes pendientes desde localStorage
     */
    loadPendingMessages() {
        if ('localStorage' in window) {
            const stored = localStorage.getItem('chat_pending_messages');
            if (stored) {
                this.pendingMessages = JSON.parse(stored);
            }
        }
    }

    /**
     * Cache de conversaciones
     */
    cacheConversaciones(conversaciones) {
        if ('localStorage' in window) {
            localStorage.setItem(
                'chat_conversaciones_cache',
                JSON.stringify({
                    data: conversaciones,
                    timestamp: Date.now()
                })
            );
        }
    }

    /**
     * Obtener conversaciones en caché
     */
    getCachedConversaciones() {
        if ('localStorage' in window) {
            const cached = localStorage.getItem('chat_conversaciones_cache');
            if (cached) {
                const parsed = JSON.parse(cached);
                return parsed.data || [];
            }
        }
        return [];
    }

    /**
     * Iniciar sincronización periódica
     */
    startSync() {
        setInterval(() => this.sync(), this.syncInterval);
    }

    /**
     * Manejar cuando se reconecta
     */
    handleOnline() {
        this.isOnline = true;
        console.log('[ChatSync] Conexión restaurada');

        // Sincronizar inmediatamente
        this.sync();

        this.notifyClients({
            type: 'ONLINE',
            timestamp: Date.now()
        });
    }

    /**
     * Manejar cuando se desconecta
     */
    handleOffline() {
        this.isOnline = false;
        console.log('[ChatSync] Conexión perdida');

        this.notifyClients({
            type: 'OFFLINE',
            timestamp: Date.now()
        });
    }

    /**
     * Notificar a todos los clientes abiertos
     */
    notifyClients(data) {
        if ('serviceWorker' in navigator && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage(data);
        }
    }
}

// Inicializar cuando esté listo
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        window.chatSync = new ChatSync();
    });
} else {
    window.chatSync = new ChatSync();
}
