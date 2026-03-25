<?php
/**
 * API: Enviar notificación push a un usuario
 * Usada internamente por el sistema cuando hay nuevos mensajes
 * POST /api/chat/send-push-notification
 */

require_once __DIR__ . '/../../includes/Database.php';
require_once __DIR__ . '/../../includes/PushNotification.php';

header('Content-Type: application/json');

$db = Database::getInstance();
$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['usuario_id']) || !isset($data['conversacion_id']) || !isset($data['contenido'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Parámetros incompletos']);
    exit;
}

try {
    $usuario_id = (int)$data['usuario_id'];
    $conversacion_id = (int)$data['conversacion_id'];
    $contenido = $data['contenido'];
    $from = $data['from'] ?? 'Nuevo mensaje';

    // Usar la clase PushNotification que ya tiene la lógica correcta
    $pushService = new PushNotification();

    // Construir título y cuerpo de la notificación
    $title = "Mensaje de " . $from;
    $body = substr($contenido, 0, 100);

    // Datos adicionales para la notificación
    $notificationData = [
        'type' => 'chat_message',
        'conversacion_id' => $conversacion_id,
        'url' => '/housekeepingv2/chats.php?conversacion=' . $conversacion_id
    ];

    // Enviar usando el método correcto de PushNotification
    $results = $pushService->sendToUser($usuario_id, $title, $body, $notificationData);

    // Contar envíos exitosos
    $enviadas = 0;
    foreach ($results as $result) {
        if (isset($result['success']) && $result['success']) {
            $enviadas++;
        }
    }

    echo json_encode([
        'success' => true,
        'enviadas' => $enviadas,
        'results' => $results
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
