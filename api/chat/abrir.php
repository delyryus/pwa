<?php
/**
 * API: Iniciar o abrir conversación
 * POST /api/chat/abrir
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

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (!isset($data['usuario_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'usuario_id requerido']);
        exit;
    }

    $usuario_id = (int)$data['usuario_id'];

    // Verificar que pueden chatear
    if (!$chatService->puedeChat($user['id'], $usuario_id)) {
        http_response_code(403);
        echo json_encode(['error' => 'No puedes chatear con este usuario']);
        exit;
    }

    $db = Database::getInstance();

    // Obtener hotel_id - intentar múltiples estrategias
    $hotel_id = null;
    
    // 1. Intentar del usuario actual
    if (!empty($user['hotel_id'])) {
        $hotel_id = (int)$user['hotel_id'];
    }
    
    // 2. Si no, del otro usuario
    if (!$hotel_id) {
        $otroUsuario = $db->fetchOne("SELECT hotel_id FROM usuarios WHERE id = ?", [$usuario_id]);
        if ($otroUsuario && !empty($otroUsuario['hotel_id'])) {
            $hotel_id = (int)$otroUsuario['hotel_id'];
        }
    }
    
    // 3. Si aún no hay, obtener el primer hotel activo
    if (!$hotel_id) {
        $primerHotel = $db->fetchOne("SELECT id FROM hoteles WHERE activo = 1 LIMIT 1");
        if ($primerHotel && !empty($primerHotel['id'])) {
            $hotel_id = (int)$primerHotel['id'];
        }
    }

    // Validación final: asegurar que el hotel existe y está activo
    if ($hotel_id) {
        $hotelExiste = $db->fetchOne("SELECT id FROM hoteles WHERE id = ?", [$hotel_id]);
        if (!$hotelExiste) {
            // Hotel no existe, obtener otro
            $otroHotel = $db->fetchOne("SELECT id FROM hoteles ORDER BY id LIMIT 1");
            if ($otroHotel) {
                $hotel_id = (int)$otroHotel['id'];
            } else {
                $hotel_id = null;
            }
        }
    }

    if (!$hotel_id) {
        http_response_code(400);
        echo json_encode(['error' => 'No hay ningún hotel configurado en el sistema. Por favor, contacta al administrador.']);
        exit;
    }

    // Obtener o crear conversación
    $conversacion = $chatService->obtenerOCrearConversacion($user['id'], $usuario_id, $hotel_id);

    if (!$conversacion) {
        http_response_code(400);
        echo json_encode(['error' => 'No se pudo crear la conversación']);
        exit;
    }

    // Obtener detalles del otro usuario para la respuesta
    $otroUsuarioId = ($conversacion['usuario1_id'] == $user['id']) ? $conversacion['usuario2_id'] : $conversacion['usuario1_id'];
    $otroUsuario = $db->fetchOne("
        SELECT u.id, u.nombre, u.apellido, r.nombre as rol 
        FROM usuarios u 
        LEFT JOIN roles r ON u.rol_id = r.id 
        WHERE u.id = ?
    ", [$otroUsuarioId]);

    // Agregar detalles del otro usuario a la respuesta
    $conversacion['otro_nombre'] = $otroUsuario['nombre'] ?? '';
    $conversacion['otro_apellido'] = $otroUsuario['apellido'] ?? '';
    $conversacion['otro_rol'] = $otroUsuario['rol'] ?? '';

    echo json_encode([
        'success' => true,
        'conversacion_id' => $conversacion['id'],
        'conversacion' => $conversacion
    ]);

} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
}
