/**
 * NotificationClient
 * Cliente SSE (Server-Sent Events) para recibir notificaciones en tiempo real
 * Usa HTTP polling via EventSource (sin dependencias)
 */

class NotificationClient {
    constructor() {
        this.eventSource = null;
        this.camaristId = null;
        this.dominio = null;
        this.isConnected = false;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 5;
        this.reconnectDelay = 3000; // 3 segundos
    }
    
    /**
     * Iniciar conexión SSE
     * @param {number} camaristId - ID de la camarista
     * @param {string} dominio - Subdominio (viaggio, admin, etc)
     */
    connect(camaristId, dominio = 'viaggio') {
        if (this.isConnected) {
            console.warn('[NotificationClient] Ya conectado');
            return;
        }
        
        this.camaristId = camaristId;
        this.dominio = dominio;
        
        const url = `/api/subscribe-notifications.php?camarista_id=${camaristId}&dominio=${dominio}`;
        
        console.log(`[NotificationClient] Conectando a: ${url}`);
        
        // Solicitar permisos para notificaciones del navegador
        this.requestNotificationPermission();
        
        try {
            this.eventSource = new EventSource(url);
            
            this.eventSource.addEventListener('connected', (event) => {
                const data = JSON.parse(event.data);
                console.log('[NotificationClient] Conectado:', data);
                this.isConnected = true;
                this.reconnectAttempts = 0;
                
                // Emitir evento personalizado
                this.emit('connected', data);
            });
            
            this.eventSource.addEventListener('notification', (event) => {
                try {
                    const notification = JSON.parse(event.data);
                    console.log('[NotificationClient] Notificación recibida:', notification);
                    
                    // Mostrar notificación del navegador
                    this.showBrowserNotification(notification);
                    
                    // Emitir evento personalizado
                    this.emit('notification', notification);
                } catch (e) {
                    console.error('[NotificationClient] Error al parsear notificación:', e);
                }
            });
            
            this.eventSource.addEventListener('ping', (event) => {
                // Keep-alive, no hacer nada
                console.log('[NotificationClient] Ping del servidor');
            });
            
            this.eventSource.addEventListener('timeout', (event) => {
                console.warn('[NotificationClient] Conexión expirada');
                this.disconnect();
                this.reconnect();
            });
            
            this.eventSource.addEventListener('error', (event) => {
                if (this.eventSource.readyState === EventSource.CLOSED) {
                    console.error('[NotificationClient] Conexión cerrada');
                    this.isConnected = false;
                    this.disconnect();
                    this.reconnect();
                }
            });
            
        } catch (error) {
            console.error('[NotificationClient] Error al conectar:', error);
            this.isConnected = false;
            this.reconnect();
        }
    }
    
    /**
     * Intentar reconectar con backoff exponencial
     */
    reconnect() {
        if (this.reconnectAttempts >= this.maxReconnectAttempts) {
            console.error('[NotificationClient] Máximos intentos de reconexión alcanzados');
            this.emit('max-retries-reached', {});
            return;
        }
        
        this.reconnectAttempts++;
        const delay = this.reconnectDelay * this.reconnectAttempts;
        
        console.log(`[NotificationClient] Reconectando en ${delay}ms (intento ${this.reconnectAttempts}/${this.maxReconnectAttempts})`);
        
        setTimeout(() => {
            this.connect(this.camaristId, this.dominio);
        }, delay);
    }
    
    /**
     * Desconectar
     */
    disconnect() {
        if (this.eventSource) {
            this.eventSource.close();
            this.eventSource = null;
        }
        this.isConnected = false;
        console.log('[NotificationClient] Desconectado');
        this.emit('disconnected', {});
    }
    
    /**
     * Mostrar notificación del navegador
     */
    showBrowserNotification(notification) {
        if (!('Notification' in window)) {
            console.warn('[NotificationClient] Browser Notifications no soportadas');
            return;
        }
        
        if (Notification.permission !== 'granted') {
            console.warn('[NotificationClient] Permisos de notificación no concedidos');
            return;
        }
        
        try {
            const notif = new Notification(notification.title, {
                body: notification.body,
                icon: '/assets/icons/icon-192x192.png',
                badge: '/assets/icons/badge-72x72.png',
                tag: notification.data?.tag || 'viaggio-notification',
                requireInteraction: false
            });
            
            // Click en la notificación
            notif.onclick = () => {
                window.focus();
                if (notification.data?.url) {
                    window.location.href = notification.data.url;
                }
                notif.close();
            };
        } catch (e) {
            console.error('[NotificationClient] Error mostrando notificación:', e);
        }
    }
    
    /**
     * Solicitar permisos para notificaciones
     */
    requestNotificationPermission() {
        if (!('Notification' in window)) {
            return;
        }
        
        if (Notification.permission === 'default') {
            Notification.requestPermission().then((permission) => {
                if (permission === 'granted') {
                    console.log('[NotificationClient] Permisos de notificación concedidos');
                } else {
                    console.warn('[NotificationClient] Permisos de notificación denegados');
                }
            });
        }
    }
    
    /**
     * Emitir eventos personalizado
     */
    emit(eventName, detail) {
        const event = new CustomEvent(`notification-${eventName}`, { detail });
        window.dispatchEvent(event);
    }
    
    /**
     * Obtener estado de conexión
     */
    getStatus() {
        return {
            connected: this.isConnected,
            camaristId: this.camaristId,
            dominio: this.dominio,
            reconnectAttempts: this.reconnectAttempts
        };
    }
}

// Crear instancia global
const wsNotificationClient = new NotificationClient();

// Exportar para uso en módulos
if (typeof module !== 'undefined' && module.exports) {
    module.exports = wsNotificationClient;
}
