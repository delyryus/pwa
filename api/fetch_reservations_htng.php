<?php
/**
 * API para obtener reservas desde HTNG ReservationLookup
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
    // Obtener todas las reservaciones usando el helper
    $result = getHTNGReservations();
    echo json_encode($result);
    
} catch (Exception $e) {
    echo json_encode(array('success' => false, 'error' => $e->getMessage(), 'reservations' => array()));
}
?>
