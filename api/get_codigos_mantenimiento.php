<?php
/**
 * API: Obtener códigos de mantenimiento
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();

// No requiere autenticación, pero si disponible mejor
if ($auth->isAuthenticated()) {
    // OK
}

$db = Database::getInstance();

try {
    $codigos = $db->fetchAll(
        "SELECT id, codigo, descripcion, categoria, tiempo_estimado, activo 
         FROM codigos_mantenimiento 
         WHERE activo = 1 
         ORDER BY categoria, codigo"
    );
    
    if (empty($codigos)) {
        echo json_encode([
            'success' => true,
            'codigos' => [],
            'message' => 'Sin códigos de mantenimiento disponibles'
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'codigos' => $codigos,
            'count' => count($codigos)
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error al obtener códigos: ' . $e->getMessage()
    ]);
}
?>
