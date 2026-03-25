/**
 * push-notifications.js
 * Módulo para gestionar notificaciones push en el cliente
 * 
 * Incluir después de pwa-init.js
 */

(function() {
    'use strict';
    
    // Extender el objeto PWA global
    const PushManager = {
        
        // Configuración
        config: {
            basePath: typeof window.APP_BASE_PATH !== 'undefined' ? window.APP_BASE_PATH : '',
            subscribeEndpoint: null, // Se establece dinámicamente
            vapidPublicKey: null // Se cargará dinámicamente
        },
        
        // Estado
        isSubscribed: false,
        subscription: null,
        
        /**
         * Inicializar el módulo de push
         */
        init: async function() {
            // Configurar endpoints dinámicamente (rutas relativas)
            if (!this.config.subscribeEndpoint) {
                this.config.subscribeEndpoint = 'api/push-subscribe.php';
            }
            
            // Verificar soporte
            if (!this.isSupported()) {
                console.log('[Push] Notificaciones push no soportadas');
                return false;
            }
            
            // Cargar clave VAPID si está disponible
            await this.loadVapidKey();
            
            // Esperar a que Service Worker esté listo
            try {
                const ready = await this.waitForServiceWorker(5000); // Esperar máximo 5 segundos
                if (!ready) {
                    console.warn('[Push] Service Worker no se activó en tiempo');
                    return false;
                }
            } catch (e) {
                console.warn('[Push] Error esperando Service Worker:', e.message);
                return false;
            }
            
            // Verificar estado de suscripción actual
            await this.checkSubscription();
            
            console.log('[Push] Inicializado. Suscrito:', this.isSubscribed);
            return true;
        },
        
        /**
         * Esperar a que Service Worker esté registrado y activo
         */
        waitForServiceWorker: async function(timeoutMs = 5000) {
            const startTime = Date.now();
            
            while (Date.now() - startTime < timeoutMs) {
                try {
                    // Verificar si hay Service Worker registrado
                    const registrations = await navigator.serviceWorker.getRegistrations();
                    if (registrations.length > 0 && registrations[0].active) {
                        console.log('[Push] Service Worker detectado y activo');
                        return true;
                    }
                } catch (e) {
                    // Continuar intentando
                }
                
                // Esperar 500ms antes de reintentar
                await new Promise(resolve => setTimeout(resolve, 500));
            }
            
            console.warn('[Push] Timeout esperando Service Worker');
            return false;
        },
        
        /**
         * Verificar si push notifications están soportadas
         */
        isSupported: function() {
            return 'serviceWorker' in navigator && 
                   'PushManager' in window && 
                   'Notification' in window;
        },
        
        /**
         * Cargar clave VAPID desde el servidor
         */
        loadVapidKey: async function() {
            try {
                const response = await fetch('api/vapid-key.php');
                if (response.ok) {
                    const data = await response.json();
                    if (data.publicKey) {
                        this.config.vapidPublicKey = data.publicKey;
                        // También actualizar en PWA global si existe
                        if (window.PWA && window.PWA.config) {
                            window.PWA.config.vapidPublicKey = data.publicKey;
                        }
                    }
                }
            } catch (e) {
                console.log('[Push] No se pudo cargar clave VAPID:', e);
            }
        },
        
        /**
         * Verificar si ya está suscrito
         */
        checkSubscription: async function() {
            try {
                // Obtener el Service Worker registrado
                const registrations = await navigator.serviceWorker.getRegistrations();
                if (registrations.length === 0) {
                    console.log('[Push] No hay Service Worker registrado');
                    return false;
                }
                
                const registration = registrations[0];
                
                // Esperar a que esté activado
                if (!registration.active && registration.installing) {
                    console.log('[Push] Service Worker instalándose...');
                    // Esperar a que se active
                    await new Promise((resolve) => {
                        const checkActive = () => {
                            if (registration.active) {
                                resolve();
                            } else {
                                setTimeout(checkActive, 100);
                            }
                        };
                        checkActive();
                    });
                }
                
                this.subscription = await registration.pushManager.getSubscription();
                this.isSubscribed = this.subscription !== null;
                console.log('[Push] Estado suscripción verificado:', this.isSubscribed);
                return this.isSubscribed;
            } catch (e) {
                console.error('[Push] Error verificando suscripción:', e.message);
                return false;
            }
        },
        
        /**
         * Solicitar permiso de notificaciones
         */
        requestPermission: async function() {
            if (Notification.permission === 'granted') {
                return true;
            }
            
            if (Notification.permission === 'denied') {
                console.log('[Push] Permiso denegado permanentemente');
                return false;
            }
            
            const permission = await Notification.requestPermission();
            return permission === 'granted';
        },
        
        /**
         * Suscribirse a notificaciones push
         */
        subscribe: async function() {
            console.log('[Push] ========== INICIANDO SUSCRIPCIÓN ==========');
            
            // Verificar permiso
            const hasPermission = await this.requestPermission();
            if (!hasPermission) {
                this.showMessage('Necesitas permitir las notificaciones para recibir alertas de tareas.', 'warning');
                return false;
            }
            console.log('[Push] ✓ Permiso de notificación granted');
            
            // Verificar clave VAPID
            if (!this.config.vapidPublicKey) {
                console.error('[Push] ✗ VAPID key no está cargada');
                this.showMessage('Error de configuración. Contacta al administrador.', 'error');
                return false;
            }
            console.log('[Push] ✓ VAPID key cargada, longitud:', this.config.vapidPublicKey.length);
            
            try {
                // Obtener el Service Worker registrado
                console.log('[Push] Obteniendo Service Workers registrados...');
                const registrations = await navigator.serviceWorker.getRegistrations();
                console.log('[Push] Service Workers encontrados:', registrations.length);
                
                if (registrations.length === 0) {
                    throw new Error('Service Worker no registrado');
                }
                
                let registration = registrations[0];
                console.log('[Push] SW Scope:', registration.scope);
                console.log('[Push] SW Active:', !!registration.active);
                console.log('[Push] SW Installing:', !!registration.installing);
                
                // Si está instalándose, esperar a que se active
                if (!registration.active && registration.installing) {
                    console.log('[Push] ⏳ SW instalándose, esperando...');
                    await new Promise((resolve, reject) => {
                        const timeout = setTimeout(() => {
                            reject(new Error('Timeout esperando SW'));
                        }, 10000);
                        
                        const checkActive = () => {
                            if (registration.active) {
                                clearTimeout(timeout);
                                console.log('[Push] ✓ SW activado');
                                resolve();
                            } else {
                                setTimeout(checkActive, 100);
                            }
                        };
                        checkActive();
                    });
                }
                
                console.log('[Push] Conectando a PushManager...');
                const pushManager = registration.pushManager;
                if (!pushManager) {
                    throw new Error('PushManager no disponible en Service Worker');
                }
                
                // Convertir clave VAPID a Uint8Array
                console.log('[Push] Convirtiendo clave VAPID...');
                console.log('[Push] VAPID key:', this.config.vapidPublicKey.substring(0, 40) + '...');
                
                let applicationServerKey;
                try {
                    applicationServerKey = this.urlBase64ToUint8Array(this.config.vapidPublicKey);
                    console.log('[Push] ✓ Clave convertida a Uint8Array, bytes:', applicationServerKey.length);
                    
                    // Validar que tenemos 65 bytes (P-256 public key)
                    if (applicationServerKey.length !== 65 && applicationServerKey.length !== 64) {
                        console.warn('[Push] ⚠️ Clave tiene', applicationServerKey.length, 'bytes, esperado 64-65');
                    }
                } catch (conversionError) {
                    console.error('[Push] ✗ Error convirtiendo VAPID key:', conversionError.message);
                    throw new Error('Error convirtiendo VAPID key: ' + conversionError.message);
                }
                
                // Crear opciones de suscripción
                const subscriptionOptions = {
                    userVisibleOnly: true,
                    applicationServerKey: applicationServerKey
                };
                console.log('[Push] Opciones de subscripción:', {
                    userVisibleOnly: subscriptionOptions.userVisibleOnly,
                    applicationServerKeyType: subscriptionOptions.applicationServerKey.constructor.name,
                    applicationServerKeyLength: subscriptionOptions.applicationServerKey.length,
                    firstByteOfKey: '0x' + subscriptionOptions.applicationServerKey[0].toString(16).padStart(2, '0')
                });
                
                // Intentar crear suscripción
                console.log('[Push] 🔐 LLAMANDO pushManager.subscribe()...');
                console.log('[Push] Navegador:', navigator.userAgent.split('Chrome/')[1]?.substring(0, 10) || 'Desconocido');
                
                let subscription;
                try {
                    subscription = await registration.pushManager.subscribe(subscriptionOptions);
                    console.log('[Push] ✓✓✓ ÉXITO: Suscripción creada en navegador ✓✓✓');
                } catch (subscribeError) {
                    console.error('[Push] ✗✗✗ ERROR EN pushManager.subscribe() ✗✗✗');
                    console.error('[Push] Tipo de error:', subscribeError.name);
                    console.error('[Push] Mensaje:', subscribeError.message);
                    console.error('[Push] Stack completo:', subscribeError.stack);
                    console.error('[Push] Constructor name:', subscribeError.constructor.name);
                    
                    // Información de debugging adicional
                    console.error('[Push] --- INFORMACIÓN ADICIONAL PARA DEBUG ---');
                    console.error('[Push] applicationServerKey completa:', applicationServerKey);
                    console.error('[Push] Tamaño de registro:', sizeof(subscriptionOptions));
                    
                    throw new Error('pushManager.subscribe() rechazó la suscripción: ' + subscribeError.message);
                }
                
                this.subscription = subscription;
                console.log('[Push] Endpoint:', this.subscription.endpoint.substring(0, 50) + '...');
                
                // Enviar suscripción al servidor
                console.log('[Push] Enviando suscripción al servidor...');
                const saved = await this.saveSubscription(this.subscription);
                
                if (saved) {
                    this.isSubscribed = true;
                    console.log('[Push] ✓ Suscripción guardada en servidor');
                    this.showMessage('¡Notificaciones activadas! Recibirás alertas de nuevas tareas.', 'success');
                    this.updateUI();
                    console.log('[Push] ========== SUSCRIPCIÓN COMPLETADA ==========');
                    return true;
                } else {
                    throw new Error('No se pudo guardar la suscripción en servidor');
                }
                
            } catch (e) {
                console.error('[Push] ✗ Error suscribiendo:', e.message);
                console.error('[Push] Stack:', e.stack);
                this.showMessage('Error al activar notificaciones: ' + e.message, 'error');
                return false;
            }
        },
        
        /**
         * Cancelar suscripción
         */
        unsubscribe: async function() {
            if (!this.subscription) {
                return true;
            }
            
            try {
                // Cancelar en el navegador
                await this.subscription.unsubscribe();
                
                // Eliminar del servidor
                await this.deleteSubscription();
                
                this.subscription = null;
                this.isSubscribed = false;
                
                this.showMessage('Notificaciones desactivadas.', 'info');
                this.updateUI();
                
                return true;
            } catch (e) {
                console.error('[Push] Error cancelando suscripción:', e.message);
                return false;
            }
        },
        
        /**
         * Guardar suscripción en el servidor
         */
        saveSubscription: async function(subscription) {
            try {
                const response = await fetch(this.config.subscribeEndpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(subscription.toJSON())
                });
                
                const data = await response.json();
                return data.success === true;
            } catch (e) {
                console.error('[Push] Error guardando suscripción:', e);
                return false;
            }
        },
        
        /**
         * Eliminar suscripción del servidor
         */
        deleteSubscription: async function() {
            try {
                const response = await fetch(this.config.subscribeEndpoint, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        endpoint: this.subscription ? this.subscription.endpoint : null
                    })
                });
                
                return response.ok;
            } catch (e) {
                console.error('[Push] Error eliminando suscripción:', e);
                return false;
            }
        },
        
        /**
         * Toggle suscripción (para botón)
         */
        toggle: async function() {
            if (this.isSubscribed) {
                return await this.unsubscribe();
            } else {
                return await this.subscribe();
            }
        },
        
        /**
         * Actualizar UI (botones, badges, etc)
         */
        updateUI: function() {
            // Buscar botones de notificación
            const buttons = document.querySelectorAll('[data-push-toggle]');
            buttons.forEach(btn => {
                if (this.isSubscribed) {
                    btn.innerHTML = '<i class="fas fa-bell-slash"></i> Desactivar Notificaciones';
                    btn.classList.remove('btn-primary');
                    btn.classList.add('btn-secondary');
                } else {
                    btn.innerHTML = '<i class="fas fa-bell"></i> Activar Notificaciones';
                    btn.classList.remove('btn-secondary');
                    btn.classList.add('btn-primary');
                }
            });
            
            // Actualizar badges de estado
            const badges = document.querySelectorAll('[data-push-status]');
            badges.forEach(badge => {
                badge.textContent = this.isSubscribed ? 'Activadas' : 'Desactivadas';
                badge.className = this.isSubscribed ? 'badge badge-success' : 'badge badge-secondary';
            });
            
            // Disparar evento personalizado
            window.dispatchEvent(new CustomEvent('push-status-changed', {
                detail: { isSubscribed: this.isSubscribed }
            }));
        },
        
        /**
         * Mostrar notificación local (para pruebas)
         */
        showLocalNotification: function(title, body, options = {}) {
            if (Notification.permission !== 'granted') {
                console.log('[Push] Sin permiso para mostrar notificaciones');
                return;
            }
            
            const defaultOptions = {
                icon: 'assets/icons/icon-192x192.png',
                badge: 'assets/icons/badge-72x72.png',
                vibrate: [200, 100, 200],
                tag: 'local-notification',
                ...options
            };
            
            new Notification(title, { body, ...defaultOptions });
        },
        
        /**
         * Helper: Convertir base64url a Uint8Array
         */
        urlBase64ToUint8Array: function(base64String) {
            console.log('[Push-Convert] === CONVERSIÓN BASE64URL → UINT8ARRAY ===');
            console.log('[Push-Convert] Input:', base64String.substring(0, 50) + '...');
            console.log('[Push-Convert] Longitud input:', base64String.length);
            
            try {
                // 1. VALIDAR FORMATO BASE64URL
                console.log('[Push-Convert] [1] VALIDANDO FORMATO...');
                const validChars = /^[A-Za-z0-9_-]*$/;
                if (!validChars.test(base64String)) {
                    const invalid = base64String.match(/[^A-Za-z0-9_-]/g) || [];
                    const uniqueInvalid = [...new Set(invalid)];
                    console.error('[Push-Convert] ✗ CARACTERES INVÁLIDOS:', uniqueInvalid.join(', '));
                    throw new Error('VAPID key contiene caracteres inválidos: ' + uniqueInvalid.join(', '));
                }
                console.log('[Push-Convert] ✓ Formato base64url válido');
                
                // 2. AGREGAR PADDING
                console.log('[Push-Convert] [2] AGREGANDO PADDING...');
                const padding = '='.repeat((4 - base64String.length % 4) % 4);
                console.log('[Push-Convert] Padding necesario:', padding.length, 'caracteres "="');
                
                // 3. CONVERTIR BASE64URL A BASE64 ESTÁNDAR
                console.log('[Push-Convert] [3] CONVIRTIENDO BASE64URL → BASE64...');
                const base64 = (base64String + padding)
                    .replace(/-/g, '+')
                    .replace(/_/g, '/');
                console.log('[Push-Convert] Base64 resultante:', base64.substring(0, 50) + '...');
                
                // 4. DECODIFICAR CON atob()
                console.log('[Push-Convert] [4] DECODIFICANDO CON atob()...');
                let rawData;
                try {
                    rawData = window.atob(base64);
                    console.log('[Push-Convert] ✓ atob() exitoso');
                } catch (decodeError) {
                    console.error('[Push-Convert] ✗ Error en atob():', decodeError.message);
                    throw new Error('No se pudo decodificar base64: ' + decodeError.message);
                }
                
                console.log('[Push-Convert] Bytes decodificados:', rawData.length);
                if (rawData.length === 65) {
                    console.log('[Push-Convert] ✓ Longitud OK (65 bytes = P-256 public key)');
                } else if (rawData.length === 33) {
                    console.log('[Push-Convert] ⚠️  Longitud inesperada (33 bytes), esperado 65');
                } else {
                    console.warn('[Push-Convert] ⚠️  LONGITUD INUSUAL:', rawData.length, 'bytes');
                }
                
                // 5. CONVERTIR A UINT8ARRAY
                console.log('[Push-Convert] [5] CONVIRTIENDO A UINT8ARRAY...');
                const outputArray = new Uint8Array(rawData.length);
                for (let i = 0; i < rawData.length; ++i) {
                    outputArray[i] = rawData.charCodeAt(i);
                }
                console.log('[Push-Convert] ✓ Uint8Array creado:', outputArray.length, 'bytes');
                
                // 6. MOSTRAR VISTA PREVIA de bytes
                console.log('[Push-Convert] [6] VISTA PREVIA de bytes...');
                const first10 = Array.from(outputArray.slice(0, Math.min(10, outputArray.length)))
                    .map(b => '0x' + b.toString(16).padStart(2, '0'))
                    .join(' ');
                console.log('[Push-Convert] Primeros 10 bytes:', first10);
                
                const last10 = Array.from(outputArray.slice(Math.max(0, outputArray.length - 10)))
                    .map(b => '0x' + b.toString(16).padStart(2, '0'))
                    .join(' ');
                console.log('[Push-Convert] Últimos 10 bytes:', last10);
                
                console.log('[Push-Convert] ✓✓✓ CONVERSIÓN COMPLETADA EXITOSAMENTE ✓✓✓');
                console.log('[Push-Convert] Este Uint8Array será pasado a pushManager.subscribe()');
                
                return outputArray;
            } catch (e) {
                console.error('[Push-Convert] ✗✗✗ ERROR FATAL EN CONVERSIÓN ✗✗✗');
                console.error('[Push-Convert] Mensaje:', e.message);
                console.error('[Push-Convert] Stack:', e.stack);
                throw e;
            }
        },
        
        /**
         * Helper: Mostrar mensaje al usuario
         */
        showMessage: function(message, type = 'info') {
            // Usar toast del PWA si existe
            if (window.PWA && typeof window.PWA.showToast === 'function') {
                window.PWA.showToast(message, type);
                return;
            }
            
            // Fallback a alert
            alert(message);
        }
    };
    
    // Exponer globalmente
    window.PushNotifications = PushManager;
    
    // Auto-inicializar cuando el DOM esté listo
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => PushManager.init());
    } else {
        PushManager.init();
    }
    
    // Configurar event listeners para botones
    document.addEventListener('click', function(e) {
        const toggleBtn = e.target.closest('[data-push-toggle]');
        if (toggleBtn) {
            e.preventDefault();
            PushManager.toggle();
        }
    });
    
})();