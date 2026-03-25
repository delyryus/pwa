<?php
/**
 * API: Obtener conversaciones del usuario
 * GET /api/chat/conversaciones
 */

ob_start();

try {
    header('Content-Type: application/json');

    require_once __DIR__ . '/../../includes/Config.php';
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

    $conversaciones = $chatService->obtenerConversaciones($user['id'], $user['hotel_id']);
    $estadisticas = $chatService->obtenerEstadisticas($user['id'], $user['hotel_id']);
    
    echo json_encode([
        'success' => true,
        'conversaciones' => $conversaciones,
        'estadisticas' => $estadisticas
    ]);
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
}