<?php
/**
 * API: Obtener notificaciones pendientes de chat
 * GET /api/chat/notificaciones
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

header('Content-Type: application/json');

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$user = $auth->getUser();
$db = Database::getInstance();

try {
    $notificaciones = $db->fetchAll("
        SELECT nc.*, c.usuario1_id, c.usuario2_id, 
               u.nombre, u.apellido, 
               m.contenido as preview
        FROM notificaciones_chat nc
        JOIN conversaciones c ON nc.conversacion_id = c.id
        JOIN mensajes m ON nc.mensaje_id = m.id
        JOIN usuarios u ON m.remitente_id = u.id
        WHERE nc.usuario_id = ? AND nc.leida = 0
        ORDER BY m.fecha_envio DESC
        LIMIT 20
    ", [$user['id']]);

    echo json_encode([
        'success' => true,
        'notificaciones' => $notificaciones,
        'count' => count($notificaciones)
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
