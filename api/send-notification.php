<?php
/**
 * api/send-notification.php
 * Endpoint para enviar notificaciones WebSocket a camaristas
 * Se conecta al servidor WebSocket local en puerto 8080
 */

header('Content-Type: application/json; charset=utf-8');

// Nota: Puedes mantener autenticación si lo necesitas
// require_once __DIR__ . '/../includes/Auth.php';
// $auth = Auth::getInstance();
// if (!$auth->isAuthenticated()) { http_response_code(401); exit; }

/**
 * SSE Notification Service
 * Almacena notificaciones en archivos para ser servidas vía Server-Sent Events
 */
class SSENotificationService {
    private $notifDir;
    
    public function __construct() {
        $this->notifDir = __DIR__ . '/../temp/notifications';
        if (!is_dir($this->notifDir)) {
            @mkdir($this->notifDir, 0755, true);
        }
    }
    
    public function sendNotification($camaristId, $title, $body, $data = []) {
        try {
            $notification = [
                'type' => 'notification',
                'camarista_id' => (int)$camaristId,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
            $filePath = $this->notifDir . '/camarista_' . $camaristId . '.json';
            
            // Leer notificaciones existentes si las hay
            $notifications = [];
            if (file_exists($filePath)) {
                $content = file_get_contents($filePath);
                $notifications = json_decode($content, true) ?? [];
            }
            
            // Agregar nueva notificación
            $notifications[] = $notification;
            
            // Guardar
            file_put_contents($filePath, json_encode($notifications, JSON_UNESCAPED_UNICODE));
            
            error_log("SSE Notification enqueued for camarista {$camaristId}: {$title}");
            return ['success' => true, 'message' => 'Notificación encolada', 'notification' => $notification];
            
        } catch (Exception $e) {
            error_log("SSE Error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}

// Parsear entrada JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
    exit;
}

$type = isset($input['type']) ? $input['type'] : '';
$sse = new SSENotificationService();

try {
    switch ($type) {
        case 'task_assigned':
            // Notificar a camarista de nueva tarea
            $camaristaId = isset($input['camarista_id']) ? (int)$input['camarista_id'] : 0;
            $habitacion = isset($input['habitacion']) ? $input['habitacion'] : '';
            $tipoLimpieza = isset($input['tipo_limpieza']) ? $input['tipo_limpieza'] : 'normal';
            
            if (!$camaristaId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'camarista_id requerido']);
                exit;
            }
            
            $tipoLabel = [
                'normal' => 'Limpieza Normal',
                'salida' => 'Checkout',
                'profunda' => 'Limpieza Profunda',
                'express' => 'Express'
            ][$tipoLimpieza] ?? $tipoLimpieza;
            
            $result = $sse->sendNotification(
                $camaristaId,
                '🛎️ Nueva Tarea Asignada',
                "Habitación {$habitacion} - {$tipoLabel}",
                [
                    'type' => 'task_assigned',
                    'habitacion' => $habitacion,
                    'tipo_limpieza' => $tipoLimpieza,
                    'url' => '/mis_tareas.php',
                    'tag' => 'task-' . $habitacion
                ]
            );
            
            echo json_encode($result);
            break;
            
        case 'multiple_tasks':
            // Notificar múltiples tareas a un camarista
            $camaristaId = isset($input['camarista_id']) ? (int)$input['camarista_id'] : 0;
            $count = isset($input['count']) ? (int)$input['count'] : 0;
            
            if (!$camaristaId || !$count) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'camarista_id y count requeridos']);
                exit;
            }
            
            $result = $sse->sendNotification(
                $camaristaId,
                '🛎️ Nuevas Tareas Asignadas',
                "Se te han asignado {$count} habitaciones",
                [
                    'type' => 'multiple_tasks',
                    'count' => $count,
                    'url' => '/mis_tareas.php',
                    'tag' => 'tasks-batch'
                ]
            );
            
            echo json_encode($result);
            break;
            
        case 'task_urgent':
            // Tarea urgente o prioridad alta
            $camaristaId = isset($input['camarista_id']) ? (int)$input['camarista_id'] : 0;
            $habitacion = isset($input['habitacion']) ? $input['habitacion'] : '';
            $mensaje = isset($input['mensaje']) ? $input['mensaje'] : 'Requiere atención inmediata';
            
            if (!$camaristaId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'camarista_id requerido']);
                exit;
            }
            
            $result = $sse->sendNotification(
                $camaristaId,
                '🚨 URGENTE: Habitación ' . $habitacion,
                $mensaje,
                [
                    'type' => 'task_urgent',
                    'habitacion' => $habitacion,
                    'url' => '/mis_tareas.php',
                    'tag' => 'urgent-' . $habitacion
                ]
            );
            
            echo json_encode($result);
            break;
            
        case 'inspection_result':
            // Notificar resultado de inspección a camarista
            $camaristaId = isset($input['camarista_id']) ? (int)$input['camarista_id'] : 0;
            $habitacion = isset($input['habitacion']) ? $input['habitacion'] : '';
            $resultado = isset($input['resultado']) ? $input['resultado'] : '';
            $puntuacion = isset($input['puntuacion']) ? (int)$input['puntuacion'] : 0;
            
            if (!$camaristaId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'camarista_id requerido']);
                exit;
            }
            
            $emoji = $resultado === 'APROBADA' ? '✅' : '❌';
            $title = $resultado === 'APROBADA' 
                ? "{$emoji} Inspección Aprobada" 
                : "{$emoji} Inspección Rechazada";
            
            $result = $sse->sendNotification(
                $camaristaId,
                $title,
                "Habitación {$habitacion} - Puntuación: {$puntuacion}/100",
                [
                    'type' => 'inspection_result',
                    'habitacion' => $habitacion,
                    'resultado' => $resultado,
                    'puntuacion' => $puntuacion,
                    'url' => '/mis_tareas.php',
                    'tag' => 'inspection-' . $habitacion
                ]
            );
            
            echo json_encode($result);
            break;
            
        case 'broadcast_supervisors':
            // Enviar a todos los supervisores - TODO: Implementar
            $title = isset($input['title']) ? $input['title'] : 'Notificación';
            $body = isset($input['body']) ? $input['body'] : '';
            $supervisor_ids = isset($input['supervisor_ids']) ? $input['supervisor_ids'] : [];
            
            $results = [];
            foreach ($supervisor_ids as $id) {
                $results[] = $sse->sendNotification($id, $title, $body, ['type' => 'broadcast']);
            }
            
            echo json_encode(['success' => true, 'results' => $results]);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Tipo de notificación no válido']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}