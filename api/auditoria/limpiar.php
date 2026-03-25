<?php
/**
 * API para limpiar rápidamente auditorías pendientes antigas
 * 
 * GET /api/auditoria/limpiar.php?tiempo=30 (elimina las de más de 30 minutos)
 * 
 * Solo para admins/auditores
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$user = $auth->getUser();
if ($user['rol_nombre'] !== 'auditor' && !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permisos']);
    exit;
}

$db = Database::getInstance();

// Obtener tiempo límite (en minutos)
$tiempo = isset($_GET['tiempo']) ? (int)$_GET['tiempo'] : 30;

try {
    // Encontrar auditorías pendientes antigas
    $antiguas = $db->fetchAll("
        SELECT id FROM auditoria_limpieza 
        WHERE estado_auditoria = 'pendiente'
        AND creado_en < DATE_SUB(NOW(), INTERVAL ? MINUTE)
    ", [$tiempo]);

    $eliminadas = 0;
    foreach ($antiguas as $aud) {
        $id = (int)$aud['id'];
        $db->execute("DELETE FROM auditoria_items WHERE auditoria_id = ?", [$id]);
        $db->execute("DELETE FROM auditoria_fotos WHERE auditoria_id = ?", [$id]);
        $db->execute("DELETE FROM auditoria_historial WHERE auditoria_id = ?", [$id]);
        $db->execute("DELETE FROM auditoria_limpieza WHERE id = ?", [$id]);
        $eliminadas++;
    }

    echo json_encode([
        'success' => true,
        'eliminadas' => $eliminadas,
        'tiempo_minutos' => $tiempo,
        'mensaje' => $eliminadas > 0 ? 
            'Se eliminaron ' . $eliminadas . ' auditoría(s) pendiente(s) de más de ' . $tiempo . ' minuto(s)' :
            'No hay auditorías pendientes antigas'
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
