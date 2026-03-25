/**
 * task-notifications.js
 * Integración de notificaciones de tareas en mis_tareas.php
 * Se conecta automáticamente al cliente de notificaciones
 */

(function() {
    // Esperar a que el DOM esté listo Y a que wsNotificationClient esté disponible
    function waitForDependencies() {
        if (typeof wsNotificationClient === 'undefined') {
            // Esperar a que se cargue el cliente
            console.log('[TaskNotifications] Esperando a NotificationClient...');
            setTimeout(waitForDependencies, 100);
            return;
        }
        
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initNotifications);
        } else {
            initNotifications();
        }
    }
    
    // Iniciar espera en el próximo tick
    setTimeout(waitForDependencies, 50);
    
    function initNotifications() {
        // Obtener ID de camarista del DOM o del servidor
        const camaristId = getCamaristId();
        
        if (!camaristId) {
            console.warn('[TaskNotifications] No se encontró ID de camarista');
            // Reintentar en 1 segundo
            setTimeout(initNotifications, 1000);
            return;
        }
        
        console.log('[TaskNotifications] Inicializando notificaciones para camarista:', camaristId);
        console.log('[TaskNotifications] wsNotificationClient disponible:', typeof wsNotificationClient !== 'undefined');
        
        // Pedir permisos de notificación
        requestNotificationPermission();
        
        // Conectar al cliente de notificaciones
        if (typeof wsNotificationClient !== 'undefined') {
            console.log('[TaskNotifications] Llamando a connect()...');
            wsNotificationClient.connect(camaristId, 'viaggio');
            
            // Escuchar notificaciones de tareas
            window.addEventListener('notification-notification', handleTaskNotification);
            window.addEventListener('notification-connected', () => {
                console.log('[TaskNotifications] ✓ Conectado. Esperando nuevas tareas...');
            });
            console.log('[TaskNotifications] ✓ Listeners registrados');
        } else {
            console.warn('[TaskNotifications] Client de notificaciones no disponible aún');
            setTimeout(initNotifications, 500);
        }
    }
    
    /**
     * Obtener ID de camarista/técnico del DOM
     * Busca en múltiples ubicaciones posibles
     */
    function getCamaristId() {
        // Opción 1: Desde variable global CAMARISTA_ID (mis_tareas.php)
        if (typeof window.CAMARISTA_ID !== 'undefined' && window.CAMARISTA_ID > 0) {
            return window.CAMARISTA_ID;
        }
        
        // Opción 2: Desde variable global TECNICO_ID (mis_tickets.php)
        if (typeof window.TECNICO_ID !== 'undefined' && window.TECNICO_ID > 0) {
            return window.TECNICO_ID;
        }
        
        // Opción 3: Desde data-attribute en el body
        let id = document.body.dataset.camaristId || document.body.dataset.tecnicoId;
        if (id) return parseInt(id);
        
        // Opción 4: Desde elemento con clase/id específico
        const element = document.getElementById('camarista-id') || 
                       document.getElementById('tecnico-id') ||
                       document.querySelector('[data-camarista-id]') ||
                       document.querySelector('[data-tecnico-id]');
        if (element) {
            id = element.dataset.camaristId || element.dataset.tecnicoId || element.textContent;
            return parseInt(id);
        }
        
        // Opción 3: Desde variable global (si existe)
        if (typeof CAMARISTA_ID !== 'undefined') {
            return CAMARISTA_ID;
        }
        
        // Opción 4: Desde localStorage (fallback)
        id = localStorage.getItem('camarista_id');
        if (id) return parseInt(id);
        
        return null;
    }
    
    /**
     * Manejar notificación de tarea recibida
     */
    function handleTaskNotification(event) {
        const notification = event.detail;
        
        // Aceptar todos los tipos de asignación (camaristas y técnicos)
        const assignmentTypes = ['task_assigned', 'multiple_tasks', 'auto_assignment', 'individual_assignment', 'route_assignment', 'ticket_assigned'];
        if (assignmentTypes.includes(notification.data?.type)) {
            
            console.log('[TaskNotifications] Nueva notificación recibida:', notification);
            
            // Actualizar la interfaz
            updateTasksList();
            
            // Mostrar toast/alerta visual
            showTaskAlert(notification);
            
            // Sonido de notificación (opcional)
            playNotificationSound();
        }
    }
    
    /**
     * Actualizar lista de tareas/tickets
     * Compatible tanto con camaristas (mis_tareas.php) como técnicos (mis_tickets.php)
     */
    function updateTasksList() {
        const camaristId = getCamaristId();
        const isTecnico = typeof window.TECNICO_ID !== 'undefined' && window.TECNICO_ID > 0;
        
        // Para técnicos: usar el API específico de tickets
        if (isTecnico) {
            console.log('[TaskNotifications] Actualizando tickets para técnico:', camaristId);
            fetch(`/api/mis_tickets.php`)
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.tickets) {
                        refreshTasksUI(data.tickets);
                        console.log('[TaskNotifications] Lista de tickets actualizada (' + data.tickets.length + ')');
                    }
                })
                .catch(e => {
                    console.error('[TaskNotifications] Error actualizando tickets:', e);
                    setTimeout(() => location.reload(), 2000);
                });
        } else {
            // Para camaristas: usar el API de tareas
            console.log('[TaskNotifications] Actualizando tareas para camarista:', camaristId);
            fetch(`/api/fetch_data.php?type=tasks&camarista_id=${camaristId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.tasks) {
                        refreshTasksUI(data.tasks);
                        console.log('[TaskNotifications] Lista de tareas actualizada');
                    }
                })
                .catch(e => {
                    console.error('[TaskNotifications] Error actualizando tareas:', e);
                    setTimeout(() => location.reload(), 2000);
                });
        }
    }
    
    /**
     * Refrescar la UI sin reload (si aplica)
     */
    function refreshTasksUI(tasks) {
        // Esto depende de tu estructura HTML
        // Ejemplo genérico:
        const tasksContainer = document.querySelector('.tasks-container') ||
                              document.querySelector('[data-tasks-container]');
        
        if (tasksContainer && typeof renderTasks === 'function') {
            // Si tienes función de render de tareas
            renderTasks(tasks, tasksContainer);
        } else {
            // Fallback
            location.reload();
        }
    }
    
    /**
     * Mostrar alerta visual de nueva tarea
     */
    function showTaskAlert(notification) {
        // Toast flotante
        const toast = document.createElement('div');
        toast.className = 'task-toast';
        toast.innerHTML = `
            <div class="task-toast-content">
                <i class="fas fa-bell"></i>
                <div>
                    <strong>${notification.title}</strong>
                    <p>${notification.body}</p>
                </div>
            </div>
        `;
        
        toast.style.cssText = `
            position: fixed;
            top: 70px;
            right: 16px;
            background: white;
            border-left: 4px solid #f39c12;
            border-radius: 8px;
            padding: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
            z-index: 9999;
            animation: slideIn 0.3s ease-out;
            max-width: 300px;
        `;
        
        const style = document.createElement('style');
        style.innerHTML = `
            @keyframes slideIn {
                from {
                    transform: translateX(400px);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            @keyframes slideOut {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(400px);
                    opacity: 0;
                }
            }
            .task-toast {
                animation: slideOut 0.3s ease-out 4000ms forwards !important;
            }
        `;
        document.head.appendChild(style);
        document.body.appendChild(toast);
        
        // Auto-remover después de 5 segundos
        setTimeout(() => {
            toast.remove();
        }, 5000);
    }
    
    /**
     * Reproducir sonido de notificación
     */
    function playNotificationSound() {
        try {
            // Crear un sonido simple usando Web Audio API
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();
            
            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);
            
            oscillator.frequency.value = 800;
            oscillator.type = 'sine';
            
            gainNode.gain.setValueAtTime(0.3, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.5);
            
            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + 0.5);
        } catch (e) {
            console.log('[TaskNotifications] Audio no disponible:', e);
        }
    }
    
    /**
     * Pedir permisos de notificación
     */
    function requestNotificationPermission() {
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission();
        }
    }
    
    // Exportar para uso global
    window.TaskNotifications = {
        refresh: updateTasksList,
        requestPermissions: requestNotificationPermission,
        getCamaristId: getCamaristId
    };
})();
