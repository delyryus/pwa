<?php
/**
 * API para obtener una reserva específica por roomNumber desde HTNG
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/HTNGHelper.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'No autenticado'));
    exit;
}

try {
    $roomNumber = isset($_GET['room']) ? trim($_GET['room']) : null;
    
    if (!$roomNumber) {
        echo json_encode(array('success' => false, 'error' => 'Room number requerido'));
        exit;
    }
    
    $logFile = __DIR__ . '/../logs/fetch_reservation_by_room_debug.log';
    @mkdir(dirname($logFile), 0777, true);
    
    @file_put_contents($logFile, date('Y-m-d H:i:s') . " - Buscando room: $roomNumber\n", FILE_APPEND);
    
    // Obtener todas las reservaciones
    $result = getHTNGReservations();
    
    @file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations returned: " . ($result['success'] ? 'success' : 'error') . " | source: " . ($result['source'] ?? 'unknown') . "\n", FILE_APPEND);
    
    if (!$result['success'] || empty($result['reservations'])) {
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - No hay reservaciones disponibles\n", FILE_APPEND);
        echo json_encode(array('success' => true, 'reservation' => null));
        exit;
    }
    
    // Buscar la habitación específica
    file_put_contents($logFile, date('Y-m-d H:i:s') . " - Buscando en " . count($result['reservations']) . " reservaciones\n", FILE_APPEND);
    
    foreach ($result['reservations'] as $reservation) {
        $resRoom = isset($reservation['roomNumber']) ? (string)$reservation['roomNumber'] : '';
        if ($resRoom === (string)$roomNumber) {
            file_put_contents($logFile, date('Y-m-d H:i:s') . " - ENCONTRADA: " . $reservation['guestName'] . " en room " . $resRoom . "\n", FILE_APPEND);
            echo json_encode(array('success' => true, 'reservation' => $reservation));
            exit;
        }
    }
    
    // No encontrada
    file_put_contents($logFile, date('Y-m-d H:i:s') . " - Room $roomNumber NO ENCONTRADA\n", FILE_APPEND);
    echo json_encode(array('success' => true, 'reservation' => null));
    
} catch (Exception $e) {
    echo json_encode(array('success' => false, 'error' => $e->getMessage()));
}
?>
