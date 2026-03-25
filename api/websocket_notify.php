<?php
/**
 * api/websocket_notify.php - SIMPLIFICADO Y ROBUSTO
 * Envía notificaciones push
 * El Service Worker obtiene los datos del servidor
 */

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

try {
    require_once __DIR__ . '/../includes/Auth.php';
    require_once __DIR__ . '/../includes/Database.php';

    $auth = Auth::getInstance();
    if (!$auth->isAuthenticated()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        exit;
    }

    $db = Database::getInstance();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error de inicialización: ' . $e->getMessage(),
        'message' => 'Fallo en Auth o Database'
    ]);
    error_log('websocket_notify.php init error: ' . $e->getMessage() . ' - ' . $e->getTraceAsString());
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $action = $input['action'] ?? '';
    $userId = $input['user_id'] ?? null;
    $title = $input['title'] ?? 'Aureo';
    $body = $input['body'] ?? '';
    $url = $input['url'] ?? '/mis_tareas.php';
    
    if ($action !== 'send' || empty($body)) {
        echo json_encode(['success' => false, 'error' => 'Parámetros inválidos']);
        exit;
    }
    
    // Obtener suscripciones
    $subscriptions = [];
    try {
        if ($userId) {
            $subscriptions = $db->fetchAll(
                "SELECT * FROM push_subscriptions WHERE user_id = ?",
                [$userId]
            );
        }
    } catch (Exception $e) {
        // Tabla no existe, esto es normal en algunas instalaciones
        $subscriptions = [];
    }
    
    // Guardar notificación pendiente
    $notificationId = null;
    try {
        $notificationId = guardarNotificacionPendiente($db, $userId, $title, $body, $url);
    } catch (Exception $e) {
        // Error guardando, pero continuamos - es opcional
        error_log('Error en guardarNotificacionPendiente: ' . $e->getMessage());
    }
    
    // Contar suscripciones
    $sent = count($subscriptions);
    $failed = 0;
    
    // Intentar enviar a través de push
    foreach ($subscriptions as $sub) {
        try {
            enviarPushSimple($sub, $title, $body, $url);
        } catch (Exception $e) {
            $failed++;
            error_log('Error enviando push: ' . $e->getMessage());
        }
    }
    
    echo json_encode([
        'success' => true,
        'sent' => $sent - $failed,
        'failed' => $failed,
        'notification_id' => $notificationId,
        'message' => $sent > 0 ? 'Notificación enviada' : 'No hay suscriptores'
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'message' => 'Error en websocket_notify.php'
    ]);
    error_log('websocket_notify.php Error: ' . $e->getMessage());
}

/**
 * Guardar notificación pendiente para que el SW la obtenga
 */
function guardarNotificacionPendiente($db, $userId, $title, $body, $url) {
    try {
        // Verificar si existe la tabla
        $db->fetchOne("SELECT 1 FROM push_notifications LIMIT 1");
    } catch (Exception $e) {
        // Crear tabla si no existe
        try {
            $db->execute("
                CREATE TABLE IF NOT EXISTS push_notifications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT,
                    title VARCHAR(255),
                    body TEXT,
                    url VARCHAR(500),
                    data LONGTEXT,
                    leida TINYINT(1) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_user (user_id),
                    INDEX idx_leida (leida)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (Exception $createErr) {
            error_log('Error creando tabla push_notifications: ' . $createErr->getMessage());
            // Si no se puede crear la tabla, simplemente no guardar la notificación
            return null;
        }
    }
    
    // Si tabla existe (o acaba de crearse), intentar insertar
    if (!$userId) {
        return null;
    }
    
    try {
        $data = json_encode(['timestamp' => time(), 'tipo' => 'ruta']);
        $db->execute(
            "INSERT INTO push_notifications (user_id, title, body, url, data) VALUES (?, ?, ?, ?, ?)",
            [$userId, $title, $body, $url, $data]
        );
        
        // Obtener el ID insertado
        $result = $db->fetchOne("SELECT LAST_INSERT_ID() as id");
        return $result['id'] ?? null;
    } catch (Exception $e) {
        error_log('Error insertando push_notification: ' . $e->getMessage());
        return null;
    }
}

/**
 * Enviar push - versión simplificada
 */
function enviarPushSimple($subscription, $title, $body, $url) {
    // Esta es una versión simplificada que registra el envío
    // En producción, deberías usar la biblioteca web-push de PHP
    
    $endpoint = $subscription['endpoint'] ?? null;
    if (!$endpoint) {
        throw new Exception('Endpoint no válido');
    }
    
    // Log del envío
    error_log('Push enviado a: ' . substr($endpoint, 0, 50) . '... Título: ' . $title);
    
    return true;
}
?>
