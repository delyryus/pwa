<?php
/**
 * DEBUG: Ver datos cargados en maintenance.php
 */

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../includes/Auth.php';
    require_once __DIR__ . '/../includes/Database.php';

    $auth = Auth::getInstance();
    if (!$auth->isAuthenticated()) {
        throw new Exception('No autenticado');
    }

    $db = Database::getInstance();

    // Códigos
    $codigos = $db->fetchAll("SELECT id, codigo, descripcion, categoria, tiempo_estimado FROM codigos_mantenimiento WHERE activo = 1 ORDER BY categoria, codigo");

    // Técnicos
    $tecnicos = $db->fetchAll("SELECT id, nombre, apellido, email FROM usuarios WHERE rol_id = 5 AND activo = 1 ORDER BY nombre, apellido");

    echo json_encode([
        'success' => true,
        'codigos_count' => count($codigos ?? []),
        'codigos_sample' => array_slice($codigos ?? [], 0, 3),
        'tecnicos_count' => count($tecnicos ?? []),
        'tecnicos_sample' => array_slice($tecnicos ?? [], 0, 3),
        'debug' => [
            'codigos_table_exists' => !empty($codigos),
            'tecnicos_table_exists' => !empty($tecnicos)
        ]
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>

