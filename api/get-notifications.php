<?php
/**
 * api/get-notifications.php
 * Endpoint de polling HTTP simple para notificaciones
 * El cliente hace requests periódicas para obtener notificaciones encoladas
 * Sin SSE, funciona con cualquier servidor web
 */

// Headers para PREVENIR cacheo en SW y navegador
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('ETag: ' . uniqid()); // Forzar revalidación cada vez

try {
    $camaristId = isset($_GET['camarista_id']) ? (int)$_GET['camarista_id'] : null;
    $tecnicoId = isset($_GET['tecnico_id']) ? (int)$_GET['tecnico_id'] : null;
    
    // Aceptar cualquiera de los dos parámetros
    $userId = $camaristId ?? $tecnicoId;
    $userType = $camaristId ? 'camarista' : 'tecnico';
    
    if (!$userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'camarista_id o tecnico_id requerido'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // Directorio de notificaciones
    $notifDir = __DIR__ . '/../temp/notifications';
    
    // Crear directorio si no existe
    if (!is_dir($notifDir)) {
        @mkdir($notifDir, 0755, true);
    }
    
    // Construir nombre de archivo según tipo de usuario
    $filename = ($userType === 'camarista') ? "camarista_{$userId}.json" : "tecnico_{$userId}.json";
    $notifFile = $notifDir . '/' . $filename;
    $notifications = [];
    
    // Leer notificaciones si existen
    if (file_exists($notifFile)) {
        $content = @file_get_contents($notifFile);
        if ($content) {
            $notifications = json_decode($content, true) ?? [];
        }
    }
    
    // Preparar respuesta
    $response = [
        'success' => true,
        'camarista_id' => $camaristId,
        'tecnico_id' => $tecnicoId,
        'notifications' => $notifications,
        'count' => count($notifications),
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    // Si había notificaciones, limpiar el archivo
    if (!empty($notifications)) {
        @unlink($notifFile);
        
        // Log
        $logLine = "[" . date('Y-m-d H:i:s') . "] Entregadas " . count($notifications) . " notificación(es) a {$userType} {$userId}\n";
        @file_put_contents(__DIR__ . '/../logs/polling-notifications.log', $logLine, FILE_APPEND);
    }
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
