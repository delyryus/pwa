<?php
/**
 * api/push-subscribe.php
 * Gestiona suscripciones a notificaciones push
 * 
 * Tabla: push_subscriptions (id, user_id, endpoint, p256dh, auth, created_at)
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', dirname(__DIR__) . '/logs/push_errors.log');

header('Content-Type: application/json; charset=utf-8');

// Función auxiliar para crear la tabla si no existe
function ensureTableExists($db) {
    try {
        // Primero verificar si existe
        $db->fetchOne("SELECT 1 FROM push_subscriptions LIMIT 1");
        return true;
    } catch (Exception $e) {
        // Tabla no existe, crear
        try {
            $db->execute("
                CREATE TABLE IF NOT EXISTS push_subscriptions (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    endpoint VARCHAR(1000) NOT NULL UNIQUE,
                    p256dh VARCHAR(255) NOT NULL,
                    auth VARCHAR(255) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_user (user_id),
                    INDEX idx_endpoint (endpoint)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            error_log('Created push_subscriptions table');
            return true;
        } catch (Exception $createErr) {
            error_log('Error creating push_subscriptions table: ' . $createErr->getMessage());
            throw new Exception('No se pude crear la tabla push_subscriptions: ' . $createErr->getMessage());
        }
    }
}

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
    $user = $auth->getUser();
    $method = $_SERVER['REQUEST_METHOD'];
    
    // Crear tabla si no existe - ANTES de cualquier operación
    ensureTableExists($db);
    
    switch ($method) {
        case 'POST':
            // Guardar nueva suscripción
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true);
            
            if (!$input) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'JSON inválido']);
                exit;
            }
            
            if (!isset($input['endpoint']) || !isset($input['keys'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Datos incompletos - falta endpoint o keys']);
                error_log('Push subscribe POST - Datos incompletos: ' . json_encode($input));
                exit;
            }
            
            $endpoint = $input['endpoint'];
            $p256dh = $input['keys']['p256dh'] ?? '';
            $authKey = $input['keys']['auth'] ?? '';
            
            if (empty($p256dh) || empty($authKey)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Keys incompletas']);
                error_log('Push subscribe POST - Keys incompletas para user ' . $user['id']);
                exit;
            }
            
            // Eliminar suscripciones anteriores del usuario
            try {
                $db->execute(
                    "DELETE FROM push_subscriptions WHERE user_id = ?",
                    [$user['id']]
                );
            } catch (Exception $delErr) {
                error_log('Error deleting old subscriptions: ' . $delErr->getMessage());
            }
            
            // Insertar nueva suscripción
            try {
                $db->execute(
                    "INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, created_at) VALUES (?, ?, ?, ?, NOW())",
                    [$user['id'], $endpoint, $p256dh, $authKey]
                );
                
                http_response_code(200);
                echo json_encode([
                    'success' => true, 
                    'message' => 'Suscripción guardada correctamente',
                    'user_id' => $user['id']
                ]);
                error_log('Push subscription saved for user ' . $user['id']);
            } catch (Exception $insertErr) {
                // Probablemente duplicate endpoint - update instead
                try {
                    $db->execute(
                        "UPDATE push_subscriptions SET user_id = ?, p256dh = ?, auth = ? WHERE endpoint = ?",
                        [$user['id'], $p256dh, $authKey, $endpoint]
                    );
                    
                    http_response_code(200);
                    echo json_encode([
                        'success' => true, 
                        'message' => 'Suscripción actualizada',
                        'user_id' => $user['id']
                    ]);
                    error_log('Push subscription updated for user ' . $user['id']);
                } catch (Exception $updateErr) {
                    http_response_code(500);
                    echo json_encode([
                        'success' => false, 
                        'error' => 'Error guardando suscripción: ' . $updateErr->getMessage()
                    ]);
                    error_log('Error saving/updating subscription: ' . $updateErr->getMessage());
                }
            }
            break;
            
        case 'DELETE':
            // Eliminar suscripción
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput, true) ?? [];
            
            try {
                if (isset($input['endpoint']) && !empty($input['endpoint'])) {
                    $db->execute(
                        "DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?",
                        [$user['id'], $input['endpoint']]
                    );
                } else {
                    $db->execute(
                        "DELETE FROM push_subscriptions WHERE user_id = ?",
                        [$user['id']]
                    );
                }
                
                http_response_code(200);
                echo json_encode(['success' => true, 'message' => 'Suscripción eliminada']);
                error_log('Push subscription deleted for user ' . $user['id']);
            } catch (Exception $delErr) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Error eliminando: ' . $delErr->getMessage()]);
                error_log('Error deleting subscription: ' . $delErr->getMessage());
            }
            break;
            
        case 'GET':
            // Verificar si el usuario tiene suscripciones activas
            try {
                $count = $db->fetchColumn(
                    "SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?",
                    [$user['id']]
                );
                
                http_response_code(200);
                echo json_encode([
                    'success' => true,
                    'subscribed' => $count > 0,
                    'count' => (int)$count
                ]);
            } catch (Exception $getErr) {
                http_response_code(200);
                echo json_encode([
                    'success' => true,
                    'subscribed' => false,
                    'count' => 0,
                    'message' => 'No se pudo verificar'
                ]);
                error_log('Error checking subscriptions: ' . $getErr->getMessage());
            }
            break;
            
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    }
    
} catch (Exception $e) {
    error_log("Push Subscribe Error: " . $e->getMessage() . " | " . $e->getTraceAsString());
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => 'Error del servidor: ' . $e->getMessage()
    ]);
}
?>