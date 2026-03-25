<?php
/**
 * API: Listado de inspecciones auditables
 * GET /api/auditoria/inspecciones.php
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/AuditoriaService.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$user = $auth->getUser();
if ($user['rol_nombre'] !== 'auditor' && !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permisos para auditar']);
    exit;
}

try {
    $service = new AuditoriaService();
    $inspecciones = $service->obtenerInspeccionesAuditable();
    
    echo json_encode([
        'success' => true,
        'total' => count($inspecciones),
        'inspecciones' => $inspecciones
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
