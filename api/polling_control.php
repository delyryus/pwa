<?php
/**
 * api/polling_control.php
 * API para controlar el polling (pausar, reanudar, limpiar)
 */

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 0);

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isSupervisor() && !$auth->isAdmin())) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$db = Database::getInstance();

$response = [
    'success' => false,
    'timestamp' => date('Y-m-d H:i:s')
];

$action = $_GET['action'] ?? null;

try {
    switch ($action) {
        case 'pause':
            $db->execute(
                "UPDATE polling_estado SET estado = 'PAUSADO', mensaje_estado = ? WHERE id = 1",
                ['Pausado por ' . $auth->getNombre() . ' en ' . date('Y-m-d H:i:s')]
            );
            $response['success'] = true;
            $response['message'] = 'Polling pausado';
            break;
            
        case 'resume':
            $db->execute(
                "UPDATE polling_estado SET estado = 'ACTIVO', mensaje_estado = ? WHERE id = 1",
                ['Reanudado por ' . $auth->getNombre() . ' en ' . date('Y-m-d H:i:s')]
            );
            $response['success'] = true;
            $response['message'] = 'Polling reanudado';
            break;
            
        case 'clear':
            $db->execute("TRUNCATE TABLE polling_log");
            $db->execute("TRUNCATE TABLE polling_eventos");
            $response['success'] = true;
            $response['message'] = 'Histórico limpiado';
            break;
            
        case 'status':
            $estado = $db->fetchOne("SELECT * FROM polling_estado WHERE id = 1");
            $stats = $db->fetchOne("SELECT * FROM polling_estadisticas_hoy");
            
            $response['success'] = true;
            $response['estado'] = $estado;
            $response['estadisticas_hoy'] = $stats;
            break;
            
        case 'manual':
            // Ejecutar polling manual
            require_once __DIR__ . '/polling_opera_http.php';
            break;
            
        default:
            http_response_code(400);
            $response['error'] = 'Acción no válida: ' . $action;
    }
    
} catch (Exception $e) {
    http_response_code(500);
    $response['error'] = $e->getMessage();
    error_log("Error en polling_control: " . $e->getMessage());
}

echo json_encode($response);
