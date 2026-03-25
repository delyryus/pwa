<?php
header('Content-Type: application/json; charset=utf-8');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => 'Datos inválidos']));
    }
    
    $type = $input['type'] ?? '';
    $camaristaId = $input['camarista_id'] ?? null;
    $tecnicoId = $input['tecnico_id'] ?? null;
    
    // Aceptar cualquiera de los dos IDs
    $userId = $camaristaId ?? $tecnicoId;
    $userType = $camaristaId ? 'camarista' : 'tecnico';
    
    if (!$userId) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => 'camarista_id o tecnico_id requerido']));
    }
    
    $notifDir = __DIR__ . '/../temp/notifications';
    if (!is_dir($notifDir)) {
        @mkdir($notifDir, 0755, true);
    }
    
    // Construir nombre de archivo según tipo de usuario
    $filename = ($userType === 'camarista') ? "camarista_{$userId}.json" : "tecnico_{$userId}.json";
    
    $notification = [
        'type' => $type ?: 'notification',
        'camarista_id' => $camaristaId ? (int)$camaristaId : null,
        'tecnico_id' => $tecnicoId ? (int)$tecnicoId : null,
        'title' => $input['title'] ?? 'Notificación',
        'body' => $input['body'] ?? '',
        'data' => $input['data'] ?? [],
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    $filePath = $notifDir . '/' . $filename;
    $notifications = [];
    
    if (file_exists($filePath)) {
        $content = @file_get_contents($filePath);
        if ($content) {
            $notifications = json_decode($content, true) ?? [];
        }
    }
    
    $notifications[] = $notification;
    @file_put_contents($filePath, json_encode($notifications, JSON_UNESCAPED_UNICODE));
    
    echo json_encode([
        'success' => true,
        'message' => 'Notificación encolada',
        'tipo_usuario' => $userType,
        'user_id' => (int)$userId
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
