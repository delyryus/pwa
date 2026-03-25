<?php
/**
 * API: Obtener técnicos de mantenimiento (usuarios con rol_id = 5)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();

// Verificar autenticación
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'No autenticado'
    ]);
    exit;
}

$db = Database::getInstance();

try {
    // Obtener usuarios con rol_id = 5 (mantenimiento)
    $tecnicos = $db->fetchAll(
        "SELECT id, nombre, apellido, email, activo 
         FROM usuarios 
         WHERE rol_id = 5 AND activo = 1
         ORDER BY nombre, apellido"
    );
    
    echo json_encode([
        'success' => true,
        'tecnicos' => $tecnicos ?? [],
        'count' => count($tecnicos ?? [])
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error al obtener técnicos: ' . $e->getMessage()
    ]);
}
?>
