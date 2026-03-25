/**
 * pwa-init.js - Inicialización de PWA
 * Incluir este script en todas las páginas para habilitar funcionalidad PWA
 */

// Definir PWA en el scope global INMEDIATAMENTE
window.PWA = window.PWA || {};

(function() {
    'use strict';

    const PWA = window.PWA = {
        // ============================================
        // CONFIGURACIÓN
        // ============================================
        config: {
            basePath: '/',
            serviceWorkerPath: 'sw.js',
            updateCheckInterval: 60 * 60 * 1000, // 1 hora
            promptInstallAfter: 3, // Visitas antes de mostrar prompt
            vapidPublicKey: null // Configurar para push notifications
        },

        // ============================================
        // INICIALIZACIÓN
        // ============================================
        init: function() {
            this.registerServiceWorker();
            this.setupInstallPrompt();
            this.setupOnlineOfflineHandlers();
            this.trackVisits();
            this.checkForUpdates();
        },

        // ============================================
        // SERVICE WORKER
        // ============================================
        registerServiceWorker: async function() {
            if (!('serviceWorker' in navigator)) {
                console.log('[PWA] Service Workers no soportados');
                return;
            }

            try {
                // Usar scope simple - en la raíz
                const registration = await navigator.serviceWorker.register(this.config.serviceWorkerPath, {
                    scope: '/'
                });

                console.log('[PWA] Service Worker registrado en scope: /', registration.scope);

                // Escuchar actualizaciones
                registration.addEventListener('updatefound', () => {
                    const newWorker = registration.installing;
                    console.log('[PWA] Nueva versión encontrada');

                    newWorker.addEventListener('statechange', () => {
                        if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                            this.showUpdateNotification();
                        }
                    });
                });

                // Guardar referencia
                this.swRegistration = registration;
                
                // Notificar que el SW está listo
                window.dispatchEvent(new CustomEvent('pwa-sw-ready', { detail: { registration } }));

            } catch (error) {
                console.error('[PWA] Error registrando Service Worker:', error.message);
            }
        },

        // ============================================
        // INSTALACIÓN (A2HS)
        // ============================================
        deferredPrompt: null,

        setupInstallPrompt: function() {
            // Capturar el evento beforeinstallprompt
            window.addEventListener('beforeinstallprompt', (e) => {
                e.preventDefault();
                this.deferredPrompt = e;
                console.log('[PWA] Prompt de instalación capturado');

                // Mostrar botón de instalación si cumple las condiciones
                const visits = this.getVisitCount();
                if (visits >= this.config.promptInstallAfter) {
                    this.showInstallButton();
                }
            });

            // Detectar si ya está instalada
            window.addEventListener('appinstalled', () => {
                console.log('[PWA] App instalada exitosamente');
                this.hideInstallButton();
                this.deferredPrompt = null;
                
                // Notificar al usuario
                this.showToast('¡App instalada correctamente!', 'success');
            });

            // Verificar si se está ejecutando como PWA
            if (window.matchMedia('(display-mode: standalone)').matches) {
                console.log('[PWA] Ejecutando como aplicación instalada');
                document.body.classList.add('pwa-standalone');
            }
        },

        showInstallButton: function() {
            // Verificar si ya existe el botón
            if (document.getElementById('pwa-install-btn')) return;

            const btn = document.createElement('button');
            btn.id = 'pwa-install-btn';
            btn.innerHTML = `
                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/>
                </svg>
                <span>Instalar App</span>
            `;
            btn.style.cssText = `
                position: fixed;
                bottom: 20px;
                left: 50%;
                transform: translateX(-50%);
                background: linear-gradient(135deg, #1a237e, #3949ab);
                color: white;
                border: none;
                padding: 14px 24px;
                border-radius: 50px;
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
                display: flex;
                align-items: center;
                gap: 10px;
                box-shadow: 0 4px 20px rgba(26, 35, 126, 0.4);
                z-index: 9999;
                animation: slideUp 0.3s ease;
            `;

            // Agregar animación
            const style = document.createElement('style');
            style.textContent = `
                @keyframes slideUp {
                    from { opacity: 0; transform: translateX(-50%) translateY(20px); }
                    to { opacity: 1; transform: translateX(-50%) translateY(0); }
                }
            `;
            document.head.appendChild(style);

            btn.addEventListener('click', () => this.promptInstall());
            document.body.appendChild(btn);

            // Auto-ocultar después de 10 segundos
            setTimeout(() => {
                if (btn.parentNode) {
                    btn.style.animation = 'slideUp 0.3s ease reverse';
                    setTimeout(() => btn.remove(), 300);
                }
            }, 10000);
        },

        hideInstallButton: function() {
            const btn = document.getElementById('pwa-install-btn');
            if (btn) btn.remove();
        },

        promptInstall: async function() {
            if (!this.deferredPrompt) {
                console.log('[PWA] No hay prompt disponible');
                return;
            }

            this.deferredPrompt.prompt();
            const { outcome } = await this.deferredPrompt.userChoice;
            
            console.log('[PWA] Resultado de instalación:', outcome);
            this.deferredPrompt = null;
            this.hideInstallButton();
        },

        // ============================================
        // ONLINE/OFFLINE
        // ============================================
        setupOnlineOfflineHandlers: function() {
            window.addEventListener('online', () => {
                console.log('[PWA] Conexión restaurada');
                document.body.classList.remove('offline');
                this.showToast('Conexión restaurada', 'success');
                this.syncPendingData();
            });

            window.addEventListener('offline', () => {
                console.log('[PWA] Sin conexión');
                document.body.classList.add('offline');
                this.showToast('Sin conexión - Modo offline', 'warning');
            });

            // Estado inicial
            if (!navigator.onLine) {
                document.body.classList.add('offline');
            }
        },

        // ============================================
        // SINCRONIZACIÓN EN BACKGROUND
        // ============================================
        syncPendingData: async function() {
            if (!('serviceWorker' in navigator) || !('sync' in window.ServiceWorkerRegistration.prototype)) {
                console.log('[PWA] Background Sync no soportado');
                return;
            }

            try {
                const registration = await navigator.serviceWorker.ready;
                await registration.sync.register('sync-tasks');
                console.log('[PWA] Sincronización programada');
            } catch (error) {
                console.error('[PWA] Error programando sync:', error);
            }
        },

        // Guardar datos para sincronizar después
        saveForSync: async function(storeName, data) {
            return new Promise((resolve, reject) => {
                const request = indexedDB.open('hk-manager-offline', 1);
                
                request.onerror = () => reject(request.error);
                
                request.onsuccess = () => {
                    const db = request.result;
                    const tx = db.transaction(storeName, 'readwrite');
                    const store = tx.objectStore(storeName);
                    store.add({ ...data, timestamp: Date.now() });
                    tx.oncomplete = () => resolve();
                    tx.onerror = () => reject(tx.error);
                };
            });
        },

        // ============================================
        // ACTUALIZACIONES
        // ============================================
        checkForUpdates: function() {
            if (!this.swRegistration) return;

            // Verificar actualizaciones periódicamente
            setInterval(() => {
                this.swRegistration.update();
            }, this.config.updateCheckInterval);
        },

        showUpdateNotification: function() {
            const banner = document.createElement('div');
            banner.id = 'pwa-update-banner';
            banner.innerHTML = `
                <span>🔄 Nueva versión disponible</span>
                <button onclick="PWA.applyUpdate()">Actualizar</button>
                <button onclick="this.parentNode.remove()">✕</button>
            `;
            banner.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                background: linear-gradient(135deg, #1a237e, #3949ab);
                color: white;
                padding: 12px 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 16px;
                z-index: 10000;
                font-size: 14px;
            `;
            
            const buttons = banner.querySelectorAll('button');
            buttons.forEach(btn => {
                btn.style.cssText = `
                    background: rgba(255,255,255,0.2);
                    border: none;
                    color: white;
                    padding: 8px 16px;
                    border-radius: 6px;
                    cursor: pointer;
                    font-weight: 600;
                `;
            });

            document.body.prepend(banner);
        },

        applyUpdate: function() {
            if (this.swRegistration && this.swRegistration.waiting) {
                this.swRegistration.waiting.postMessage({ action: 'skipWaiting' });
            }
            window.location.reload();
        },

        // ============================================
        // PUSH NOTIFICATIONS
        // ============================================
        requestNotificationPermission: async function() {
            if (!('Notification' in window)) {
                console.log('[PWA] Notificaciones no soportadas');
                return false;
            }

            const permission = await Notification.requestPermission();
            console.log('[PWA] Permiso de notificaciones:', permission);
            return permission === 'granted';
        },

        subscribeToPush: async function() {
            if (!this.config.vapidPublicKey) {
                console.log('[PWA] VAPID key no configurada');
                return null;
            }

            try {
                const registration = await navigator.serviceWorker.ready;
                const subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: this.urlBase64ToUint8Array(this.config.vapidPublicKey)
                });

                console.log('[PWA] Suscrito a push:', subscription);
                return subscription;
            } catch (error) {
                console.error('[PWA] Error suscribiendo a push:', error);
                return null;
            }
        },

        urlBase64ToUint8Array: function(base64String) {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            const rawData = window.atob(base64);
            const outputArray = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) {
                outputArray[i] = rawData.charCodeAt(i);
            }
            return outputArray;
        },

        // ============================================
        // HELPERS
        // ============================================
        trackVisits: function() {
            const visits = this.getVisitCount() + 1;
            localStorage.setItem('pwa_visits', visits.toString());
        },

        getVisitCount: function() {
            return parseInt(localStorage.getItem('pwa_visits') || '0', 10);
        },

        showToast: function(message, type = 'info') {
            // Usar toast existente si hay uno
            if (typeof window.showToast === 'function') {
                window.showToast(message, type);
                return;
            }

            // Crear toast simple
            const toast = document.createElement('div');
            toast.textContent = message;
            toast.style.cssText = `
                position: fixed;
                bottom: 80px;
                left: 50%;
                transform: translateX(-50%);
                background: ${type === 'success' ? '#28a745' : type === 'warning' ? '#f39c12' : '#333'};
                color: white;
                padding: 12px 24px;
                border-radius: 8px;
                font-size: 14px;
                z-index: 9999;
                animation: slideUp 0.3s ease;
            `;
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        },

        // ============================================
        // API PÚBLICA
        // ============================================
        isInstalled: function() {
            return window.matchMedia('(display-mode: standalone)').matches ||
                   window.navigator.standalone === true;
        },

        isOnline: function() {
            return navigator.onLine;
        },

        clearCache: async function() {
            if (this.swRegistration && this.swRegistration.active) {
                return new Promise((resolve) => {
                    const messageChannel = new MessageChannel();
                    messageChannel.port1.onmessage = (event) => resolve(event.data);
                    this.swRegistration.active.postMessage(
                        { action: 'clearCache' },
                        [messageChannel.port2]
                    );
                });
            }
        }
    };

    // Inicializar cuando el DOM esté listo
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => PWA.init());
    } else {
        PWA.init();
    }

    console.log('[PWA] Módulo cargado correctamente');

})();