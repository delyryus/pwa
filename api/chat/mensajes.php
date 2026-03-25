<?php
/**
 * API: Obtener mensajes de una conversación
 * GET /api/chat/mensajes?conversacion_id=ID&limit=50&offset=0
 */

ob_start();

try {
    header('Content-Type: application/json');

    require_once __DIR__ . '/../../includes/Auth.php';
    require_once __DIR__ . '/../../includes/Database.php';
    require_once __DIR__ . '/../../includes/ChatService.php';

    $auth = Auth::getInstance();
    if (!$auth->isAuthenticated()) {
        http_response_code(401);
        echo json_encode(['error' => 'No autorizado']);
        exit;
    }

    $user = $auth->getUser();
    $chatService = new ChatService();
    $db = Database::getInstance();

    $conversacion_id = isset($_GET['conversacion_id']) ? (int)$_GET['conversacion_id'] : 0;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

    if (!$conversacion_id) {
        http_response_code(400);
        echo json_encode(['error' => 'conversacion_id requerido']);
        exit;
    }

    // Verificar que el usuario es parte de la conversación
    $conversacion = $db->fetchOne(
        "SELECT * FROM conversaciones WHERE id = ?",
        [$conversacion_id]
    );

    if (!$conversacion || 
        ($conversacion['usuario1_id'] != $user['id'] && $conversacion['usuario2_id'] != $user['id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'No tienes acceso a esta conversación']);
        exit;
    }

    // Marcar como leído
    $chatService->marcarComoLeido($conversacion_id, $user['id']);

    // Obtener mensajes
    $mensajes = $chatService->obtenerMensajes($conversacion_id, $limit, $offset);

    echo json_encode([
        'success' => true,
        'mensajes' => $mensajes
    ]);
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
}
