<?php
/**
 * api/get_pending_notification.php
 * El Service Worker llama a este endpoint para obtener los datos de la notificación
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

require_once __DIR__ . '/../includes/Database.php';

$db = Database::getInstance();

try {
    // Obtener la notificación más reciente no leída
    $notification = $db->fetchOne(
        "SELECT * FROM push_notifications WHERE leida = 0 ORDER BY created_at DESC LIMIT 1"
    );
    
    if ($notification) {
        // Marcar como leída
        $db->execute("UPDATE push_notifications SET leida = 1 WHERE id = ?", [$notification['id']]);
        
        echo json_encode([
            'success' => true,
            'notification' => [
                'title' => $notification['title'],
                'body' => $notification['body'],
                'url' => $notification['url'],
                'icon' => '/housekeepingv2/assets/icons/icon-192x192.png',
                'badge' => '/housekeepingv2/assets/icons/badge-72x72.png',
                'tag' => 'hk-' . $notification['id'],
                'timestamp' => strtotime($notification['created_at']) * 1000
            ]
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'notification' => [
                'title' => '🔔 Housekeeping',
                'body' => 'Tienes una nueva notificación',
                'url' => '/housekeepingv2/mis_tareas.php',
                'icon' => '/housekeepingv2/assets/icons/icon-192x192.png'
            ]
        ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'notification' => [
            'title' => '🔔 Housekeeping',
            'body' => 'Nueva actualización disponible',
            'url' => '/housekeepingv2/mis_tareas.php',
            'icon' => '/housekeepingv2/assets/icons/icon-192x192.png'
        ]
    ]);
}