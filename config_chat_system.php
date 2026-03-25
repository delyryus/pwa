<?php
/**
 * config_chat_system.php
 * Configuración global del sistema de chats
 * Importar en el inicio de la aplicación si se necesita personalizar
 */

// ==========================================
// CONFIGURACIÓN DE CHATS
// ==========================================

// Tiempo de polling (en milisegundos)
define('CHAT_POLL_INTERVAL', 3000);

// Límite de mensajes por página
define('CHAT_MESSAGES_LIMIT', 50);

// Tiempo de timeout para notificaciones push (segundos)
define('CHAT_PUSH_TIMEOUT', 2);

// Habilitar caché de conversaciones offline
define('CHAT_OFFLINE_CACHE', true);

// Habilitar notificaciones push
define('CHAT_ENABLE_PUSH_NOTIFICATIONS', true);

// Habilitar background sync
define('CHAT_ENABLE_BACKGROUND_SYNC', true);

// Días de retención de mensajes (0 = indefinido)
define('CHAT_MESSAGE_RETENTION_DAYS', 0);

// ==========================================
// CONFIGURACIÓN DE BASE DE DATOS
// ==========================================

// Tabla de conversaciones
define('CHAT_TABLE_CONVERSATIONS', 'conversaciones');

// Tabla de mensajes
define('CHAT_TABLE_MESSAGES', 'mensajes');

// Tabla de notificaciones
define('CHAT_TABLE_NOTIFICATIONS', 'notificaciones_chat');

// Tabla de usuarios bloqueados
define('CHAT_TABLE_BLOCKED_USERS', 'usuarios_bloqueados');

// ==========================================
// CONFIGURACIÓN DE NOTIFICACIONES
// ==========================================

// Endpoint para enviar notificaciones push
define('CHAT_PUSH_NOTIFICATION_ENDPOINT', 'http://localhost/api/chat/send-push-notification.php');

// Incluir preview en notificaciones
define('CHAT_NOTIFICATION_PREVIEW_LENGTH', 100);

// ==========================================
// CONFIGURACIÓN DE SEGURIDAD
// ==========================================

// Máximo de intentos fallidos de chat
define('CHAT_MAX_FAILED_ATTEMPTS', 5);

// Bloquear después de X intentos
define('CHAT_BLOCK_AFTER_ATTEMPTS', true);

// Roles que pueden iniciar conversaciones
$CHAT_ALLOWED_ROLES = ['admin', 'supervisor'];

// Roles que pueden solo responder
$CHAT_REPLY_ONLY_ROLES = ['camarista', 'mantenimiento'];

// ==========================================
// FUNCIONES AUXILIARES
// ==========================================

/**
 * Obtener configuración de chats
 */
function getChatConfig($key, $default = null) {
    $config = [
        'poll_interval' => CHAT_POLL_INTERVAL,
        'messages_limit' => CHAT_MESSAGES_LIMIT,
        'push_timeout' => CHAT_PUSH_TIMEOUT,
        'offline_cache' => CHAT_OFFLINE_CACHE,
        'enable_push' => CHAT_ENABLE_PUSH_NOTIFICATIONS,
        'enable_sync' => CHAT_ENABLE_BACKGROUND_SYNC
    ];
    
    return isset($config[$key]) ? $config[$key] : $default;
}

/**
 * Obtener roles permitidos para iniciar chat
 */
function getChatInitiatorRoles() {
    global $CHAT_ALLOWED_ROLES;
    return $CHAT_ALLOWED_ROLES;
}

/**
 * Obtener roles permitidos para responder solo
 */
function getChatReplyOnlyRoles() {
    global $CHAT_REPLY_ONLY_ROLES;
    return $CHAT_REPLY_ONLY_ROLES;
}

/**
 * Verificar si un rol puede iniciar chats
 */
function canUserInitiateChat($role) {
    return in_array($role, getChatInitiatorRoles());
}

/**
 * Verificar si un rol solo puede responder
 */
function isUserReplyOnly($role) {
    return in_array($role, getChatReplyOnlyRoles());
}

// ==========================================
// LOG DE CHATS (opcional)
// ==========================================

/**
 * Registrar actividad de chat
 */
function logChatActivity($action, $user_id, $conversacion_id, $details = null) {
    if (!defined('CHAT_ENABLE_LOGGING') || !CHAT_ENABLE_LOGGING) {
        return;
    }
    
    $log_file = __DIR__ . '/logs/chat_activity.log';
    $timestamp = date('Y-m-d H:i:s');
    $log_entry = "[$timestamp] User:$user_id | Conv:$conversacion_id | Action:$action";
    
    if ($details) {
        $log_entry .= " | Details:" . json_encode($details);
    }
    
    $log_entry .= "\n";
    
    @file_put_contents($log_file, $log_entry, FILE_APPEND);
}

/**
 * Obtener estadísticas de uso de chats
 */
function getChatUsageStats($db, $days = 30) {
    $since = date('Y-m-d H:i:s', strtotime("-$days days"));
    
    $total_messages = $db->fetchColumn(
        "SELECT COUNT(*) FROM " . CHAT_TABLE_MESSAGES . " WHERE fecha_envio > ?",
        [$since]
    );
    
    $active_conversations = $db->fetchColumn(
        "SELECT COUNT(DISTINCT conversacion_id) FROM " . CHAT_TABLE_MESSAGES . " WHERE fecha_envio > ?",
        [$since]
    );
    
    $active_users = $db->fetchColumn(
        "SELECT COUNT(DISTINCT remitente_id) FROM " . CHAT_TABLE_MESSAGES . " WHERE fecha_envio > ?",
        [$since]
    );
    
    return [
        'total_messages' => (int)$total_messages,
        'active_conversations' => (int)$active_conversations,
        'active_users' => (int)$active_users,
        'period_days' => $days
    ];
}

// ==========================================
// MANTENIMIENTO
// ==========================================

/**
 * Limpiar conversaciones inactivas
 */
function cleanupInactiveConversations($db, $days = 90) {
    $date = date('Y-m-d H:i:s', strtotime("-$days days"));
    
    return $db->execute(
        "UPDATE " . CHAT_TABLE_CONVERSATIONS . " SET activa = 0 WHERE ultima_actividad < ? AND activa = 1",
        [$date]
    );
}

/**
 * Limpiar mensajes antiguos
 */
function cleanupOldMessages($db, $retention_days = 365) {
    if ($retention_days === 0) return 0;
    
    $date = date('Y-m-d H:i:s', strtotime("-$retention_days days"));
    
    return $db->execute(
        "DELETE FROM " . CHAT_TABLE_MESSAGES . " WHERE fecha_envio < ?",
        [$date]
    );
}

/**
 * Limpiar notificaciones leídas antiguas
 */
function cleanupOldNotifications($db, $days = 30) {
    $date = date('Y-m-d H:i:s', strtotime("-$days days"));
    
    return $db->execute(
        "DELETE FROM " . CHAT_TABLE_NOTIFICATIONS . " WHERE leida = 1 AND fecha_creacion < ?",
        [$date]
    );
}

// ==========================================
// VALIDACIÓN Y SANITIZACIÓN
// ==========================================

/**
 * Validar contenido de mensaje
 */
function validateChatMessage($contenido) {
    // No puede estar vacío
    if (empty(trim($contenido))) {
        return ['valid' => false, 'error' => 'El mensaje no puede estar vacío'];
    }
    
    // Máximo de caracteres (por defecto 5000)
    $max_length = defined('CHAT_MAX_MESSAGE_LENGTH') ? CHAT_MAX_MESSAGE_LENGTH : 5000;
    if (strlen($contenido) > $max_length) {
        return ['valid' => false, 'error' => "El mensaje no puede exceder $max_length caracteres"];
    }
    
    return ['valid' => true];
}

/**
 * Sanitizar contenido de mensaje
 */
function sanitizeChatMessage($contenido) {
    // Eliminar espacios en blanco extras
    $contenido = trim($contenido);
    
    // Escapar HTML
    $contenido = htmlspecialchars($contenido, ENT_QUOTES, 'UTF-8');
    
    return $contenido;
}

// ==========================================
// WEBHOOKS (Opcional - para integraciones)
// ==========================================

/**
 * Disparar webhook cuando hay nuevo mensaje
 * Ejemplo: Integración con Slack, Discord, etc.
 */
function triggerChatWebhooks($event, $data) {
    if (!defined('CHAT_WEBHOOKS_ENABLED') || !CHAT_WEBHOOKS_ENABLED) {
        return;
    }
    
    $webhooks = defined('CHAT_WEBHOOKS') ? CHAT_WEBHOOKS : [];
    
    foreach ($webhooks as $webhook) {
        if ($webhook['events'] && in_array($event, $webhook['events'])) {
            // Enviar POST al webhook
            $ch = curl_init($webhook['url']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode([
                    'event' => $event,
                    'data' => $data,
                    'timestamp' => time()
                ]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT => 5
            ]);
            curl_exec($ch);
            curl_close($ch);
        }
    }
}

// ==========================================
// RATE LIMITING (Opcional)
// ==========================================

/**
 * Verificar rate limit de mensajes
 */
function checkChatRateLimit($user_id, $max_per_minute = 10) {
    if (!function_exists('apcu_fetch')) {
        return true; // APCu no disponible, permitir siempre
    }
    
    $key = "chat_rate_limit_$user_id";
    $count = apcu_fetch($key, $success);
    
    if (!$success) {
        $count = 0;
    }
    
    if ($count >= $max_per_minute) {
        return false;
    }
    
    apcu_store($key, $count + 1, 60);
    return true;
}
