<?php
/**
 * includes/pwa-nav-mobile.php
 * Navbar PWA específica para camaristas y técnicos de mantenimiento
 * Solo se carga en móvil/PWA
 * 
 * Incluye:
 * - Bottom Navigation para tareas/tickets
 * - Bell icon con modal de control de notificaciones push
 * - Dark mode toggle
 * - Logout
 */

if (!isset($auth)) {
    $auth = Auth::getInstance();
}

$navUser = $auth->getUser();
$navIsCamarista = $auth->isCamarista();
$navIsMantenimiento = $auth->isMantenimiento();

// Solo mostrar si es camarista o mantenimiento
if (!($navIsCamarista || $navIsMantenimiento)) {
    return;
}

// Obtener nombre del sistema
$navSistemaNombre = 'Aureo';
if (class_exists('Config')) {
    $navConfig = Config::getInstance();
    $navSistemaNombre = $navConfig->get('sistema_nombre', 'Aureo');
}

// Página actual
if (!isset($currentPage)) {
    $scriptName = basename($_SERVER['SCRIPT_FILENAME'], '.php');
    $currentPageMap = array(
        'mis_tareas' => 'mis_tareas',
        'mis_tickets' => 'mis_tickets',
    );
    $navCurrentPage = isset($currentPageMap[$scriptName]) ? $currentPageMap[$scriptName] : '';
} else {
    $navCurrentPage = $currentPage;
}
?>

<!-- PWA MOBILE TOP BAR -->
<div class="pwa-mobile-top-bar">
    <div class="pwa-bar-brand">
        <i class="fas fa-concierge-bell"></i>
        <span><?php echo htmlspecialchars($navSistemaNombre); ?></span>
    </div>
    
    <div class="pwa-bar-actions">
        <!-- Bell: Notification Settings -->
        <button class="pwa-btn-icon" id="btnNotificationSettings" title="Notificaciones">
            <i class="fas fa-bell"></i>
            <span class="notification-badge" id="notificationBadgePWA" style="display: none;">0</span>
        </button>
        
        <!-- Dark Mode Toggle -->
        <button class="pwa-btn-icon" id="darkTogglePWA" title="Modo oscuro">
            <i class="fas fa-moon"></i>
        </button>
        
        <!-- Logout -->
        <a href="api/logout.php" class="pwa-btn-icon" title="Cerrar sesión">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</div>

<!-- MODAL NOTIFICATION SETTINGS -->
<div class="pwa-notification-modal" id="notificationModal">
    <div class="pwa-modal-content">
        <div class="pwa-modal-header">
            <h3><i class="fas fa-bell"></i> Notificaciones</h3>
            <button class="pwa-modal-close" id="closeNotificationModal">&times;</button>
        </div>
        
        <div class="pwa-modal-body">
            <!-- Status de notificaciones push -->
            <div class="notification-status-section">
                <h4>Notificaciones de tareas</h4>
                <div class="notification-toggle">
                    <label class="toggle-switch">
                        <input type="checkbox" id="pushNotificationToggle">
                        <span class="slider"></span>
                    </label>
                    <span id="pushStatusText">Deshabilitadas</span>
                </div>
                <p class="notification-help-text" id="pushHelpText">
                    Recibe alertas cuando se te asigne una tarea
                </p>
            </div>
            
            <!-- Sound notification -->
            <div class="notification-status-section">
                <h4>Sonido</h4>
                <div class="notification-toggle">
                    <label class="toggle-switch">
                        <input type="checkbox" id="soundToggle">
                        <span class="slider"></span>
                    </label>
                    <span id="soundStatusText">Deshabilitado</span>
                </div>
            </div>
            
            <!-- Last sync info -->
            <div class="sync-info">
                <small id="syncInfo">Última sincronización: nunca</small>
            </div>
        </div>
        
        <div class="pwa-modal-footer">
            <button class="btn-secondary" id="closeNotificationBtn">Cerrar</button>
        </div>
    </div>
</div>

<style>
/* PWA Mobile Top Bar */
.pwa-mobile-top-bar {
    background: linear-gradient(135deg, var(--primary, #1a237e) 0%, var(--primary-light, #3949ab) 100%);
    padding: 12px 16px;
    padding-top: max(12px, env(safe-area-inset-top));
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: white;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: auto;
    min-height: 56px;
    z-index: 1000;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

body.dark .pwa-mobile-top-bar {
    background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
}

.pwa-bar-brand {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 700;
    font-size: 16px;
    flex: 1;
}

.pwa-bar-brand i {
    font-size: 20px;
}

.pwa-bar-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.pwa-btn-icon {
    background: rgba(255,255,255,0.2);
    border: none;
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 18px;
    transition: all 0.2s;
    position: relative;
    text-decoration: none;
}

.pwa-btn-icon:hover,
.pwa-btn-icon:active {
    background: rgba(255,255,255,0.3);
}

/* Notification Badge */
.notification-badge {
    position: absolute;
    top: 8px;
    right: 8px;
    background: #ef5350;
    color: white;
    border-radius: 50%;
    width: 20px;
    height: 20px;
    font-size: 11px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    animation: badgePulse 2s infinite;
}

@keyframes badgePulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.1); }
}

/* Notification Modal */
.pwa-notification-modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.6);
    z-index: 2000;
    align-items: flex-end;
    justify-content: center;
}

.pwa-notification-modal.show {
    display: flex;
}

.pwa-modal-content {
    background: white;
    border-radius: 20px 20px 0 0;
    width: 100%;
    max-width: 600px;
    animation: slideUp 0.3s ease;
    max-height: 80vh;
    overflow-y: auto;
}

body.dark .pwa-modal-content {
    background: var(--card-bg, #1e1e1e);
    color: var(--text-dark, #e0e0e0);
}

@keyframes slideUp {
    from {
        transform: translateY(100%);
    }
    to {
        transform: translateY(0);
    }
}

.pwa-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
    border-bottom: 1px solid var(--border, #e0e0e0);
    position: sticky;
    top: 0;
    background: white;
}

body.dark .pwa-modal-header {
    background: var(--card-bg, #1e1e1e);
    border-bottom-color: var(--border, #333);
}

.pwa-modal-header h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
}

.pwa-modal-close {
    background: none;
    border: none;
    font-size: 28px;
    cursor: pointer;
    color: var(--text-dark, #212529);
    padding: 0;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
}

body.dark .pwa-modal-close {
    color: var(--text-dark, #e0e0e0);
}

.pwa-modal-body {
    padding: 20px;
}

.notification-status-section {
    margin-bottom: 24px;
}

.notification-status-section h4 {
    margin: 0 0 12px 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--text-dark, #212529);
}

body.dark .notification-status-section h4 {
    color: var(--text-dark, #e0e0e0);
}

.notification-toggle {
    display: flex;
    align-items: center;
    gap: 12px;
}

.toggle-switch {
    position: relative;
    display: inline-block;
    width: 48px;
    height: 28px;
}

.toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .3s;
    border-radius: 28px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 22px;
    width: 22px;
    left: 3px;
    bottom: 3px;
    background-color: white;
    transition: .3s;
    border-radius: 50%;
}

input:checked + .slider {
    background-color: #28a745;
}

input:checked + .slider:before {
    transform: translateX(20px);
}

.notification-help-text {
    margin: 8px 0 0 0;
    font-size: 12px;
    color: var(--text-muted, #6c757d);
}

body.dark .notification-help-text {
    color: var(--text-muted, #9e9e9e);
}

.sync-info {
    text-align: center;
    padding: 12px;
    background: var(--light, #f8f9fc);
    border-radius: 8px;
    margin-top: 16px;
    font-size: 12px;
    color: var(--text-muted, #6c757d);
}

body.dark .sync-info {
    background: rgba(255,255,255,0.05);
    color: var(--text-muted, #9e9e9e);
}

.pwa-modal-footer {
    padding: 16px 20px;
    border-top: 1px solid var(--border, #e0e0e0);
    display: flex;
    gap: 12px;
}

body.dark .pwa-modal-footer {
    border-top-color: var(--border, #333);
}

.btn-secondary {
    flex: 1;
    padding: 12px 20px;
    background: var(--light, #f8f9fc);
    color: var(--text-dark, #212529);
    border: none;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
    font-size: 15px;
}

body.dark .btn-secondary {
    background: rgba(255,255,255,0.1);
    color: var(--text-dark, #e0e0e0);
}

.btn-secondary:active {
    opacity: 0.8;
}

/* Note: body padding is set in the page-specific CSS */

/* Status text styling */
#pushStatusText,
#soundStatusText {
    font-size: 14px;
    color: var(--text-muted, #6c757d);
    margin-left: 8px;
}

body.dark #pushStatusText,
body.dark #soundStatusText {
    color: var(--text-muted, #9e9e9e);
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // =====================
    // Dark Mode Toggle
    // =====================
    const darkTogglePWA = document.getElementById('darkTogglePWA');
    if (darkTogglePWA) {
        // Verificar estado guardado
        if (localStorage.getItem('dark') === '1') {
            document.body.classList.add('dark');
            darkTogglePWA.querySelector('i').className = 'fas fa-sun';
        }
        
        darkTogglePWA.addEventListener('click', function(e) {
            e.preventDefault();
            document.body.classList.toggle('dark');
            const isDark = document.body.classList.contains('dark');
            localStorage.setItem('dark', isDark ? '1' : '0');
            this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
        });
    }
    
    // =====================
    // Notification Modal
    // =====================
    const btnNotificationSettings = document.getElementById('btnNotificationSettings');
    const notificationModal = document.getElementById('notificationModal');
    const closeNotificationModal = document.getElementById('closeNotificationModal');
    const closeNotificationBtn = document.getElementById('closeNotificationBtn');
    const pushNotificationToggle = document.getElementById('pushNotificationToggle');
    const soundToggle = document.getElementById('soundToggle');
    
    // Open notification modal
    if (btnNotificationSettings) {
        btnNotificationSettings.addEventListener('click', function(e) {
            e.preventDefault();
            notificationModal.classList.add('show');
            loadNotificationStatus();
        });
    }
    
    // Close notification modal
    if (closeNotificationModal) {
        closeNotificationModal.addEventListener('click', function() {
            notificationModal.classList.remove('show');
        });
    }
    
    if (closeNotificationBtn) {
        closeNotificationBtn.addEventListener('click', function() {
            notificationModal.classList.remove('show');
        });
    }
    
    // Close on outside click
    if (notificationModal) {
        notificationModal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.classList.remove('show');
            }
        });
    }
    
    // =====================
    // Push Notification Toggle
    // =====================
    if (pushNotificationToggle) {
        pushNotificationToggle.addEventListener('change', function() {
            const isEnabled = this.checked;
            updatePushNotificationStatus(isEnabled);
        });
    }
    
    // =====================
    // Sound Toggle
    // =====================
    if (soundToggle) {
        soundToggle.addEventListener('change', function() {
            const isEnabled = this.checked;
            localStorage.setItem('notification_sound', isEnabled ? '1' : '0');
            document.getElementById('soundStatusText').textContent = isEnabled ? 'Habilitado' : 'Deshabilitado';
        });
    }
    
    // =====================
    // Load notification status
    // =====================
    function loadNotificationStatus() {
        // Load push notification status
        const pushEnabled = localStorage.getItem('push_notifications_enabled') === '1';
        pushNotificationToggle.checked = pushEnabled;
        document.getElementById('pushStatusText').textContent = pushEnabled ? 'Habilitadas' : 'Deshabilitadas';
        
        // Load sound status
        const soundEnabled = localStorage.getItem('notification_sound') === '1';
        soundToggle.checked = soundEnabled;
        document.getElementById('soundStatusText').textContent = soundEnabled ? 'Habilitado' : 'Deshabilitado';
        
        // Update sync info
        const lastSync = localStorage.getItem('last_notification_sync');
        if (lastSync) {
            const date = new Date(parseInt(lastSync));
            document.getElementById('syncInfo').textContent = 'Última sincronización: ' + date.toLocaleTimeString('es-ES');
        }
    }
    
    // =====================
    // Update push notification status
    // =====================
    function updatePushNotificationStatus(enabled) {
        if (enabled) {
            // Request notification permission
            if ('Notification' in window) {
                if (Notification.permission === 'granted') {
                    enablePushNotifications();
                } else if (Notification.permission !== 'denied') {
                    Notification.requestPermission().then(function(permission) {
                        if (permission === 'granted') {
                            enablePushNotifications();
                        } else {
                            pushNotificationToggle.checked = false;
                            showError('Permiso de notificaciones denegado');
                        }
                    });
                } else {
                    pushNotificationToggle.checked = false;
                    showError('Tienes que habilitar notificaciones en el navegador');
                }
            } else {
                pushNotificationToggle.checked = false;
                showError('Este navegador no soporta notificaciones');
            }
        } else {
            disablePushNotifications();
        }
    }
    
    function enablePushNotifications() {
        localStorage.setItem('push_notifications_enabled', '1');
        document.getElementById('pushStatusText').textContent = 'Habilitadas';
        localStorage.setItem('last_notification_sync', Date.now().toString());
    }
    
    function disablePushNotifications() {
        localStorage.setItem('push_notifications_enabled', '0');
        document.getElementById('pushStatusText').textContent = 'Deshabilitadas';
    }
    
    function showError(message) {
        alert(message); // Simple alert - could be improved with toast
    }
    
    // =====================
    // Update notification badge
    // =====================
    function updateNotificationBadge() {
        fetch('api/chat/notificaciones-no-leidas.php')
            .then(response => {
                if (!response.ok) return null;
                return response.json();
            })
            .then(data => {
                if (!data || !data.success) {
                    const badge = document.getElementById('notificationBadgePWA');
                    if (badge) badge.style.display = 'none';
                    return;
                }
                
                if (data.count > 0) {
                    const badge = document.getElementById('notificationBadgePWA');
                    if (badge) {
                        badge.textContent = data.count > 99 ? '99+' : data.count;
                        badge.style.display = 'flex';
                    }
                } else {
                    const badge = document.getElementById('notificationBadgePWA');
                    if (badge) badge.style.display = 'none';
                }
            })
            .catch(error => {
                // Silently ignore
            });
    }
    
    // Initial load
    updateNotificationBadge();
    
    // Poll every 5 seconds
    setInterval(updateNotificationBadge, 5000);
    
    // =====================
    // Push Notification Subscription
    // =====================
    function registerPushNotifications() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            return; // Push not supported
        }
        
        navigator.serviceWorker.ready.then(function(registration) {
            // Check if user wants push notifications
            const pushEnabled = localStorage.getItem('push_notifications_enabled') === '1';
            
            if (!pushEnabled) {
                return;
            }
            
            // Check if already subscribed
            registration.pushManager.getSubscription().then(function(subscription) {
                if (subscription) {
                    // Already subscribed, send to server to keep it fresh
                    sendSubscriptionToServer(subscription);
                } else {
                    // Not subscribed, ask for permission and subscribe
                    if (Notification.permission === 'granted') {
                        subscribeToPushNotifications(registration);
                    }
                }
            });
        });
    }
    
    function subscribeToPushNotifications(registration) {
        // Get VAPID public key from server
        fetch('api/vapid-key.php')
            .then(response => response.json())
            .then(data => {
                if (!data.publicKey) {
                    throw new Error('No VAPID key from server');
                }
                
                const options = {
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(data.publicKey)
                };
                
                registration.pushManager.subscribe(options)
                    .then(subscription => {
                        sendSubscriptionToServer(subscription);
                    })
                    .catch(error => {
                        console.error('[Push] Error subscribing:', error);
                    });
            })
            .catch(error => {
                console.error('[Push] Error getting VAPID key:', error);
            });
    }
    
    function sendSubscriptionToServer(subscription) {
        // Extract the necessary data from the subscription object
        const subscriptionJson = subscription.toJSON();
        
        fetch('api/push-subscribe.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                endpoint: subscriptionJson.endpoint,
                keys: {
                    p256dh: subscriptionJson.keys.p256dh,
                    auth: subscriptionJson.keys.auth
                }
            })
        })
        .then(response => response.json())
        .then(data => {
            localStorage.setItem('last_notification_sync', Date.now().toString());
            console.log('[Push] Subscription sent to server:', data);
        })
        .catch(error => {
            console.error('[Push] Error sending subscription:', error);
        });
    }
    
    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding)
            .replace(/\-/g, '+')
            .replace(/_/g, '/');
        
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        
        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        
        return outputArray;
    }
    
    // Register service worker and push notifications
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js', { scope: '/' })
            .then(registration => {
                console.log('[SW] Registered successfully');
                registerPushNotifications();
            })
            .catch(error => {
                console.error('[SW] Registration failed:', error);
            });
    }
});
</script>
