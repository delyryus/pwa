/**
 * NotificationClient (Polling Version)
 * Cliente HTTP Polling para recibir notificaciones en tiempo real
 * Hace requests periódicas al servidor para obtener notificaciones encoladas
 * Compatible con todos los servidores web (sin necesidad de SSE)
 */

class NotificationClient {
    constructor() {
        this.camaristId = null;
        this.dominio = null;
        this.isConnected = false;
        this.pollingInterval = null;
        this.pollingDelay = 2000; // 2 segundos entre polls
        this.maxPollingDelay = 30000; // Máximo 30 segundos
    }
    
    /**
     * Iniciar polling para notificaciones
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
        
        console.log(`[NotificationClient] Iniciando polling para camarista ${camaristId}`);
        
        // Solicitar permisos para notificaciones del navegador
        this.requestNotificationPermission();
        
        // Marcar como conectado INMEDIATAMENTE
        this.isConnected = true;
        console.log(`[NotificationClient] Enviando evento connected...`);
        
        // Emitir evento de conexión
        this.emit('connected', {
            camarista_id: camaristId,
            dominio: dominio,
            timestamp: new Date().toISOString()
        });
        
        // Usar setTimeout para dar chance al navegador de procesar el evento
        setTimeout(() => {
            // Realizar primer poll inmediatamente
            this.poll();
            
            // Iniciar polling periódico
            if (this.pollingInterval) {
                clearInterval(this.pollingInterval);
            }
            
            this.pollingInterval = setInterval(() => {
                this.poll();
            }, this.pollingDelay);
        }, 100); // 100ms de delay
        
        // IMPORTANTE: Detectar cuando la PWA vuelve a foreground
        // Las PWAs pueden pausar timers cuando están en background
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                console.log('[NotificationClient] 📱 App en background');
            } else {
                console.log('[NotificationClient] 📱 App volvió a foreground - haciendo poll inmediato');
                // Hacer poll inmediato cuando vuelve a foreground
                this.poll();
                // Resetear el polling para que no tenga desfase
                if (this.pollingInterval) {
                    clearInterval(this.pollingInterval);
                }
                this.pollingInterval = setInterval(() => {
                    this.poll();
                }, this.pollingDelay);
            }
        });
    }
    
    /**
     * Realizar una request de polling al servidor
     */
    poll() {
        if (!this.isConnected || !this.camaristId) {
            return;
        }
        
        // Usar 'tecnico_id' si el ID viene de TECNICO_ID (mis_tickets.php)
        // o 'camarista_id' si viene de CAMARISTA_ID (mis_tareas.php)
        const isTecnico = typeof window.TECNICO_ID !== 'undefined' && window.TECNICO_ID > 0;
        const paramName = isTecnico ? 'tecnico_id' : 'camarista_id';
        const url = `/api/get-notifications.php?${paramName}=${this.camaristId}`;
        
        fetch(url)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                return response.text();
            })
            .then(textResponse => {
                try {
                    // Intentar parsear como JSON
                    const result = JSON.parse(textResponse);
                    
                    if (result.success && Array.isArray(result.notifications)) {
                        // Procesar cada notificación recibida
                        result.notifications.forEach(notification => {
                            console.log('[NotificationClient] Notificación recibida:', notification);
                            
                            // Mostrar notificación del navegador
                            this.showBrowserNotification(notification);
                            
                            // Emitir evento personalizado
                            this.emit('notification', notification);
                        });
                        
                        // Reducir delay si hay notificaciones (más responsivo)
                        if (result.count > 0) {
                            this.pollingDelay = 500; // 500ms
                        }
                    } else if (!result.success) {
                        console.error('[NotificationClient] Error del servidor:', result.error);
                    }
                } catch (jsonError) {
                    // Error al parsear JSON - mostrar respuesta real para debugging
                    console.error('[NotificationClient] Respuesta no es JSON válido:');
                    console.error(textResponse.substring(0, 500)); // Primeros 500 caracteres
                    console.error('Error:', jsonError.message);
                }
            })
            .catch(error => {
                console.error('[NotificationClient] Error en polling:', error);
                // Aumentar delay en caso de error
                this.pollingDelay = Math.min(this.pollingDelay * 1.5, this.maxPollingDelay);
            });
    }
    
    /**
     * Desconectar
     */
    disconnect() {
        if (this.pollingInterval) {
            clearInterval(this.pollingInterval);
            this.pollingInterval = null;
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
            pollingDelay: this.pollingDelay
        };
    }
}

// Crear instancia global
const wsNotificationClient = new NotificationClient();

// Auto-conectar si CAMARISTA_ID o TECNICO_ID está disponible
function autoConnectIfReady() {
    // Opción 1: CAMARISTA_ID (mis_tareas.php)
    if (typeof window.CAMARISTA_ID !== 'undefined' && window.CAMARISTA_ID > 0) {
        console.log('[NotificationClient] Auto-conectando con CAMARISTA_ID:', window.CAMARISTA_ID);
        wsNotificationClient.connect(window.CAMARISTA_ID, 'viaggio');
    }
    // Opción 2: TECNICO_ID (mis_tickets.php)
    else if (typeof window.TECNICO_ID !== 'undefined' && window.TECNICO_ID > 0) {
        console.log('[NotificationClient] Auto-conectando con TECNICO_ID:', window.TECNICO_ID);
        wsNotificationClient.connect(window.TECNICO_ID, 'viaggio');
    }
    // Opción 3: Desde localStorage (usado por test-notifications-debug.html)
    else if (localStorage.getItem('camarista_id')) {
        const id = parseInt(localStorage.getItem('camarista_id'));
        console.log('[NotificationClient] Auto-conectando con localStorage camarista_id:', id);
        wsNotificationClient.connect(id, 'viaggio');
    }
    else if (localStorage.getItem('tecnico_id')) {
        const id = parseInt(localStorage.getItem('tecnico_id'));
        console.log('[NotificationClient] Auto-conectando con localStorage tecnico_id:', id);
        wsNotificationClient.connect(id, 'viaggio');
    }
    else {
        // Reintentar en 100ms
        setTimeout(autoConnectIfReady, 100);
    }
}

// Intentar auto-conectar inmediatamente
autoConnectIfReady();

// Exportar para uso en módulos
if (typeof module !== 'undefined' && module.exports) {
    module.exports = wsNotificationClient;
}
