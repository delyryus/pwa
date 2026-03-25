<?php
ob_start();

try {
    header('Content-Type: application/json');
    
    require_once '../../includes/Auth.php';
    require_once '../../includes/Database.php';

    $auth = Auth::getInstance();
    
    if (!$auth->isAuthenticated()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        ob_end_clean();
        exit;
    }

    $user = $auth->getUser();
    $usuarioId = $user['id'];
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['conversacion_id'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'conversacion_id requerido']);
        ob_end_clean();
        exit;
    }

    $db = Database::getInstance();

    // Marcar como leídas todas las notificaciones de esta conversación para este usuario
    $db->execute(
        "UPDATE notificaciones_chat SET leida = 1 WHERE conversacion_id = ? AND usuario_id = ? AND leida = 0",
        [$data['conversacion_id'], $usuarioId]
    );
    
    ob_end_clean();
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Notificaciones marcadas como leídas'
    ]);

} catch (Throwable $e) {
    ob_end_clean();
    error_log('Error en marcar-notificaciones-leidas.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error al marcar notificaciones',
        'debug' => $e->getMessage()
    ]);
}
