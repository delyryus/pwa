<?php
/**
 * API: Enviar mensaje
 * POST /api/chat/enviar
 */

// Desactivar advertencias deprecadas que interfieren con JSON
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 0);

// Iniciar buffer de salida para capturar errores
ob_start();

try {
    // Establecer header ANTES que cualquier cosa
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    
    // Includes con manejo de errores
    if (!file_exists(__DIR__ . '/../../includes/Config.php')) {
        throw new Exception('Archivo Config.php no encontrado en ' . __DIR__ . '/../../includes/Config.php');
    }
    require_once __DIR__ . '/../../includes/Config.php';
    
    if (!file_exists(__DIR__ . '/../../includes/Auth.php')) {
        throw new Exception('Archivo Auth.php no encontrado');
    }
    require_once __DIR__ . '/../../includes/Auth.php';
    
    if (!file_exists(__DIR__ . '/../../includes/Database.php')) {
        throw new Exception('Archivo Database.php no encontrado');
    }
    require_once __DIR__ . '/../../includes/Database.php';
    
    if (!file_exists(__DIR__ . '/../../includes/ChatService.php')) {
        throw new Exception('Archivo ChatService.php no encontrado');
    }
    require_once __DIR__ . '/../../includes/ChatService.php';

    // Verificar que las clases existen
    if (!class_exists('Auth')) {
        throw new Exception('Clase Auth no encontrada');
    }
    if (!class_exists('Database')) {
        throw new Exception('Clase Database no encontrada');
    }
    if (!class_exists('ChatService')) {
        throw new Exception('Clase ChatService no encontrada');
    }

    $auth = Auth::getInstance();
    if (!$auth->isAuthenticated()) {
        http_response_code(401);
        echo json_encode(['error' => 'No autorizado']);
        exit;
    }

    $user = $auth->getUser();
    if (!$user || !isset($user['id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Usuario inválido']);
        exit;
    }

    $chatService = new ChatService();
    $db = Database::getInstance();

    $input = file_get_contents('php://input');
    if (empty($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'Body vacío']);
        exit;
    }

    $data = json_decode($input, true);
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(['error' => 'JSON inválido']);
        exit;
    }

    if (!isset($data['conversacion_id']) || !isset($data['contenido'])) {
        http_response_code(400);
        echo json_encode(['error' => 'conversacion_id y contenido requeridos']);
        exit;
    }

    $conversacion_id = (int)$data['conversacion_id'];
    $contenido = trim($data['contenido']);
    $tipo = $data['tipo'] ?? 'texto';
    $ruta_archivo = $data['ruta_archivo'] ?? null;

    if (empty($contenido)) {
        http_response_code(400);
        echo json_encode(['error' => 'El contenido no puede estar vacío']);
        exit;
    }

    // Verificar que el usuario es parte de la conversación
    $conversacion = $db->fetchOne(
        "SELECT * FROM conversaciones WHERE id = ?",
        [$conversacion_id]
    );

    if (!$conversacion) {
        http_response_code(404);
        echo json_encode(['error' => 'Conversación no encontrada']);
        exit;
    }

    if (($conversacion['usuario1_id'] != $user['id'] && $conversacion['usuario2_id'] != $user['id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'No tienes acceso a esta conversación']);
        exit;
    }

    // Enviar mensaje
    $mensaje = $chatService->enviarMensaje(
        $conversacion_id, 
        $user['id'], 
        $contenido, 
        $tipo, 
        $ruta_archivo
    );

    if (is_array($mensaje) && isset($mensaje['error'])) {
        http_response_code(400);
        echo json_encode($mensaje);
        exit;
    }

    echo json_encode([
        'success' => true,
        'mensaje' => $mensaje
    ]);
    ob_end_flush();

} catch (Throwable $e) {
    // Limpiar el buffer para no devolver output anterior
    ob_end_clean();
    
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'type' => get_class($e)
    ]);
}
?>
