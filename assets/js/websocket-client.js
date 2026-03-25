/**
 * WebSocket Notification Client
 * Conetar a servidor WebSocket y recibir notificaciones en tiempo real
 */

class NotificationClient {
    constructor(options = {}) {
        this.wsUrl = options.wsUrl || this.getWebSocketUrl();
        this.camaristId = options.camaristId || null;
        this.dominio = options.dominio || this.getDominio();
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 5;
        this.reconnectDelay = 3000;
        this.pingInterval = null;
        this.ws = null;
        
        console.log('[WS] Cliente inicializado');
        console.log('[WS] URL:', this.wsUrl);
        console.log('[WS] Dominio:', this.dominio);
    }
    
    getWebSocketUrl() {
        // Detectar si usamos HTTPS o HTTP, y puerto del WebSocket
        const protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        const host = window.location.host;
        return `${protocol}//${host}:8080`;
    }
    
    getDominio() {
        // Detectar dominio desde la URL
        const hostname = window.location.hostname;
        
        // Ejemplos:
        // viaggio.gnbhconsulting.com.mx -> viaggio
        // admin.gnbhconsulting.com.mx -> admin
        // gnbhconsulting.com.mx -> default
        
        const parts = hostname.split('.');
        if (parts.length > 3 || hostname.includes('viaggio') || hostname.includes('admin')) {
            return parts[0];
        }
        return 'default';
    }
    
    connect(camaristId) {
        if (!camaristId) {
            console.error('[WS] camaristId es requerido');
            return;
        }
        
        this.camaristId = camaristId;
        
        console.log(`[WS] Conectando como camarista ${camaristId}...`);
        
        try {
            this.ws = new WebSocket(this.wsUrl);
            
            this.ws.onopen = () => this.onOpen();
            this.ws.onmessage = (e) => this.onMessage(e);
            this.ws.onclose = () => this.onClose();
            this.ws.onerror = (e) => this.onError(e);
            
        } catch (e) {
            console.error('[WS] Error conectando:', e);
            this.scheduleReconnect();
        }
    }
    
    onOpen() {
        console.log('[WS] ✓ Conectado al servidor');
        this.reconnectAttempts = 0;
        
        // Registrarse con el servidor
        this.send({
            type: 'register',
            camarista_id: this.camaristId,
            dominio: this.dominio
        });
        
        // Enviar ping cada 30 segundos para mantener viva la conexión
        if (this.pingInterval) clearInterval(this.pingInterval);
        this.pingInterval = setInterval(() => {
            if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                this.send({ type: 'ping' });
            }
        }, 30000);
    }
    
    onMessage(event) {
        try {
            const msg = JSON.parse(event.data);
            
            console.log('[WS] Mensaje recibido:', msg.type, msg);
            
            switch (msg.type) {
                case 'registered':
                    console.log(`✓ Registrado como camarista ${msg.camarista_id}`);
                    this.onRegistered(msg);
                    break;
                    
                case 'notification':
                    console.log('🔔 Notificación:', msg.title);
                    this.onNotification(msg);
                    break;
                    
                case 'pong':
                    // Ignora pong silenciosamente
                    break;
                    
                default:
                    console.log('[WS] Mensaje:', msg);
            }
        } catch (e) {
            console.error('[WS] Error procesando mensaje:', e);
        }
    }
    
    onClose() {
        console.log('[WS] ✗ Desconectado del servidor');
        
        if (this.pingInterval) {
            clearInterval(this.pingInterval);
        }
        
        this.scheduleReconnect();
    }
    
    onError(error) {
        console.error('[WS] Error en WebSocket:', error);
    }
    
    scheduleReconnect() {
        if (this.reconnectAttempts >= this.maxReconnectAttempts) {
            console.error('[WS] Máximo de intentos de reconexión alcanzado');
            return;
        }
        
        this.reconnectAttempts++;
        console.log(`[WS] Reconectando en ${this.reconnectDelay}ms (intento ${this.reconnectAttempts}/${this.maxReconnectAttempts})`);
        
        setTimeout(() => {
            if (this.camaristId) {
                this.connect(this.camaristId);
            }
        }, this.reconnectDelay);
    }
    
    send(data) {
        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
            this.ws.send(JSON.stringify(data));
        } else {
            console.warn('[WS] WebSocket no disponible para enviar');
        }
    }
    
    // Eventos personalizados que puedes sobrescribir
    onRegistered(msg) {
        // Sobrescribe en tu código si necesitas hacer algo al registrarse
    }
    
    onNotification(msg) {
        // Mostrar notificación nativa del sistema
        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification(msg.title, {
                body: msg.body,
                icon: '/assets/icons/icon-192x192.png',
                badge: '/assets/icons/badge-72x72.png',
                tag: 'notification',
                requireInteraction: true
            });
        }
        
        // Emitir evento personalizado para que la app lo escuche
        window.dispatchEvent(new CustomEvent('ws-notification', {
            detail: msg
        }));
    }
    
    disconnect() {
        if (this.ws) {
            this.ws.close();
            this.ws = null;
        }
        
        if (this.pingInterval) {
            clearInterval(this.pingInterval);
        }
        
        console.log('[WS] Desconectado manualmente');
    }
}

// Crear instancia global
const wsNotificationClient = new NotificationClient();

// Exportar para uso en otros módulos
if (typeof module !== 'undefined' && module.exports) {
    module.exports = NotificationClient;
}
