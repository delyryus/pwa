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
    $db = Database::getInstance();

    // Contar notificaciones no leídas para este usuario
    $count = $db->fetchColumn(
        "SELECT COUNT(*) FROM notificaciones_chat WHERE usuario_id = ? AND leida = 0",
        [$usuarioId]
    );
    
    ob_end_clean();
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'count' => (int)$count
    ]);

} catch (Throwable $e) {
    ob_end_clean();
    error_log('Error en notificaciones-no-leidas.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error al obtener notificaciones',
        'debug' => $e->getMessage()
    ]);
}
