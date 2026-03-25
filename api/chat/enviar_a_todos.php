<?php
/**
 * Enviar mensaje a todos los usuarios activos del sistema de chat
 * POST /api/chat/enviar_a_todos.php
 * Params: { "contenido": "mensaje", "tipo": "texto" }
 */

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
if (!$user || !isset($user['id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Usuario inválido']);
    exit;
}

// Solo admins y supervisores pueden enviar a todos
if (!in_array($user['rol_nombre'], ['admin', 'supervisor'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permisos']);
    exit;
}

// Leer el mensaje
$data = json_decode(file_get_contents('php://input'), true);
if (!isset($data['contenido']) || trim($data['contenido']) === '') {
    http_response_code(400);
    echo json_encode(['error' => 'El contenido no puede estar vacío']);
    exit;
}
$contenido = trim($data['contenido']);
$tipo = $data['tipo'] ?? 'texto';

$db = Database::getInstance();
$chatService = new ChatService();

// Obtener todos los usuarios activos excepto el remitente
$usuarios = $db->fetchAll("SELECT id, hotel_id FROM usuarios WHERE activo = 1 AND id != ?", [$user['id']]);

$resultados = [];
foreach ($usuarios as $u) {
    // Obtener o crear conversación
    $conversacion = $chatService->obtenerOCrearConversacion($user['id'], $u['id'], $u['hotel_id']);
    if ($conversacion && isset($conversacion['id'])) {
        $res = $chatService->enviarMensaje($conversacion['id'], $user['id'], $contenido, $tipo);
        $resultados[] = [
            'usuario_id' => $u['id'],
            'conversacion_id' => $conversacion['id'],
            'resultado' => $res
        ];
    }
}

echo json_encode([
    'success' => true,
    'enviados' => count($resultados),
    'detalles' => $resultados
]);
