no/**
 * notification-poller.js
 * Actualiza el contador de mensajes sin leer en todas las páginas
 * Se carga en el layout base para estar disponible en todas las páginas
 */

class NotificationPoller {
    constructor() {
        this.pollInterval = 5000; // 5 segundos
        this.init();
    }

    init() {
        // Cargar notificaciones inmediatamente
        this.updateNotifications();
        
        // Luego hacer polling cada 5 segundos
        setInterval(() => this.updateNotifications(), this.pollInterval);
    }

    async updateNotifications() {
        try {
            const response = await fetch('api/chat/conversaciones.php');
            const data = await response.json();

            if (data.success && data.estadisticas) {
                this.updateBadges(data.estadisticas);
            }
        } catch (error) {
            console.error('Error actualizando notificaciones:', error);
        }
    }

    updateBadges(estadisticas) {
        const mensajesSinLeer = estadisticas.mensajes_sin_leer || 0;

        // Actualizar badge en link Mensajes (navbar)
        const navBadge = document.getElementById('chatNotificationBadge');
        if (navBadge) {
            if (mensajesSinLeer > 0) {
                navBadge.textContent = mensajesSinLeer;
                navBadge.style.display = 'inline-flex';
            } else {
                navBadge.style.display = 'none';
            }
        }

        // Actualizar badge en campanita
        const bellBadge = document.getElementById('notificationBadge');
        if (bellBadge) {
            if (mensajesSinLeer > 0) {
                bellBadge.textContent = mensajesSinLeer;
                bellBadge.style.display = 'inline-flex';
            } else {
                bellBadge.style.display = 'none';
            }
        }

        // Actualizar PWA Badge
        if ('setAppBadge' in navigator) {
            if (mensajesSinLeer > 0) {
                navigator.setAppBadge(mensajesSinLeer);
            } else {
                navigator.clearAppBadge();
            }
        }
    }
}

// Inicializar cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', () => {
    window.notificationPoller = new NotificationPoller();
});
