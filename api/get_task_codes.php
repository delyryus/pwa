<?php
/**
 * api/get_task_codes.php - Retorna los task codes disponibles
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$db = Database::getInstance();

try {
    // Obtener todos los task codes activos, ordenados
    $taskCodes = $db->fetchAll(
        "SELECT id, codigo, nombre, descripcion, tipo_limpieza, color, icono 
         FROM task_codes 
         WHERE activo = 1 
         ORDER BY tipo_limpieza, orden, nombre"
    );
    
    echo json_encode([
        'success' => true,
        'task_codes' => $taskCodes ?: []
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
