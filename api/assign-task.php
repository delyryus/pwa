<?php
/**
 * api/assign-task.php
 * Asignar tarea a camarista y enviar notificación en tiempo real
 */

header('Content-Type: application/json; charset=utf-8');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => 'Datos inválidos']));
    }
    
    $camaristaId = $input['camarista_id'] ?? null;
    $habitacion = $input['room_number'] ?? $input['habitacion'] ?? '';
    $tipoLimpieza = $input['cleaning_type'] ?? $input['tipo_limpieza'] ?? 'normal';
    
    if (!$camaristaId) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => 'camarista_id requerido']));
    }
    
    // TODO: Aquí va tu código para guardar la tarea en la base de datos
    // $result = Database::getInstance()->execute(...);
    
    // Enviar notificación al camarista
    $notifDir = __DIR__ . '/../temp/notifications';
    if (!is_dir($notifDir)) {
        @mkdir($notifDir, 0755, true);
    }
    
    $tipoLabel = [
        'normal' => 'Limpieza Normal',
        'salida' => 'Checkout',
        'profunda' => 'Limpieza Profunda',
        'express' => 'Express',
        'turndown' => 'Turndown'
    ][$tipoLimpieza] ?? $tipoLimpieza;
    
    $notification = [
        'type' => 'notification',
        'camarista_id' => (int)$camaristaId,
        'title' => '🛎️ Nueva Tarea Asignada',
        'body' => "Habitación {$habitacion} - {$tipoLabel}",
        'data' => [
            'type' => 'task_assigned',
            'habitacion' => $habitacion,
            'tipo_limpieza' => $tipoLimpieza,
            'url' => '/mis_tareas.php',
            'tag' => 'task-' . $habitacion
        ],
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    $filePath = $notifDir . '/camarista_' . $camaristaId . '.json';
    $notifications = [];
    
    if (file_exists($filePath)) {
        $content = @file_get_contents($filePath);
        if ($content) {
            $notifications = json_decode($content, true) ?? [];
        }
    }
    
    $notifications[] = $notification;
    @file_put_contents($filePath, json_encode($notifications, JSON_UNESCAPED_UNICODE));
    
    // Log
    $logLine = "[" . date('Y-m-d H:i:s') . "] Tarea asignada a camarista {$camaristaId}: habitación {$habitacion}\n";
    @file_put_contents(__DIR__ . '/../logs/task-assignments.log', $logLine, FILE_APPEND);
    
    echo json_encode([
        'success' => true,
        'message' => 'Tarea asignada y notificación enviada',
        'camarista_id' => (int)$camaristaId,
        'room' => $habitacion
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
