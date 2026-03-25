<?php
/**
 * API: Gestión de auditorías (CRUD)
 * GET - Obtener auditoría
 * POST - Crear auditoría
 * PUT - Actualizar auditoría
 */

// Iniciar sesión para rastrear creaciones
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/AuditoriaService.php';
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

$method = $_SERVER['REQUEST_METHOD'];
$service = new AuditoriaService();

try {
    switch ($method) {
        case 'GET':
            // Obtener auditoría específica
            if (isset($_GET['id'])) {
                $auditoria = $service->obtenerDetalleAuditoria((int)$_GET['id']);
                if (!$auditoria) {
                    http_response_code(404);
                    echo json_encode(['error' => 'Auditoría no encontrada']);
                    exit;
                }
                
                // Obtener historial
                $auditoria['historial'] = $service->obtenerHistorial($auditoria['id']);
                
                echo json_encode(['success' => true, 'auditoria' => $auditoria]);
            } 
            // Listar auditorías de una inspección
            else if (isset($_GET['inspeccion_id'])) {
                $auditorias = $service->obtenerAuditoriasPorInspeccion((int)$_GET['inspeccion_id']);
                echo json_encode(['success' => true, 'auditorias' => $auditorias]);
            } 
            // Estadísticas
            else if (isset($_GET['stats'])) {
                $stats = $service->obtenerEstadisticas($user['id']);
                echo json_encode(['success' => true, 'estadisticas' => $stats]);
            }
            // Auditorías del usuario actual
            else if (isset($_GET['user_auditorias'])) {
                $auditorias = $service->obtenerAuditoriasPorUsuario($user['id']);
                echo json_encode(['success' => true, 'auditorias' => $auditorias]);
            }
            // Discrepancias (items corregidos)
            else if (isset($_GET['discrepancias'])) {
                try {
                    $discrepancias = $service->obtenerDiscrepancias();
                    echo json_encode(['success' => true, 'discrepancias' => $discrepancias]);
                } catch (Exception $e) {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'error' => 'Error obteniendo discrepancias: ' . $e->getMessage()]);
                }
            }
            break;

        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            
            if (isset($data['action'])) {
                switch ($data['action']) {
                    case 'crear':
                        // Validar que se proporcionó inspeccion_id
                        if (!isset($data['inspeccion_id']) || !is_numeric($data['inspeccion_id'])) {
                            http_response_code(400);
                            echo json_encode(['error' => 'ID de inspección inválido']);
                            exit;
                        }
                        
                        $inspeccion_id = (int)$data['inspeccion_id'];
                        
                        // Crear nueva auditoría (incluye validación interna contra duplicados)
                        $resultado = $service->crearAuditoria($inspeccion_id, $user['id']);
                        if (isset($resultado['error'])) {
                            http_response_code(400);
                        }
                        echo json_encode($resultado);
                        break;

                    case 'actualizar_item':
                        // Actualizar ítem de la auditoría
                        $resultado = $service->actualizarItemAuditoria(
                            $data['item_id'],
                            $data['estado'],
                            $data['comentario'] ?? ''
                        );
                        echo json_encode($resultado);
                        break;

                    case 'guardar_foto':
                        // Guardar foto de auditoría
                        $resultado = $service->guardarFotoAuditoria(
                            $data['auditoria_id'],
                            $data['item_id'] ?? null,
                            $data['ruta_foto'],
                            $data['descripcion'] ?? '',
                            $data['tipo_foto'] ?? 'general',
                            $user['id']
                        );
                        echo json_encode($resultado);
                        break;

                    case 'completar':
                        // Primero, actualizar todos los items de la auditoría
                        if (isset($data['items']) && is_array($data['items'])) {
                            foreach ($data['items'] as $item) {
                                // Soportar tanto sistema antiguo (estado) como nuevo (calificacion)
                                if (isset($item['calificacion'])) {
                                    // Sistema nuevo: calificación 1-5
                                    $service->actualizarItemAuditoria(
                                        $item['item_id'],
                                        null,  // estado
                                        null,  // comentario
                                        $item['calificacion']  // calificacion
                                    );
                                } else {
                                    // Sistema antiguo: estado (corroborado/corregido)
                                    $service->actualizarItemAuditoria(
                                        $item['item_id'],
                                        $item['estado'] ?? 'corroborado',
                                        $item['comentario'] ?? ''
                                    );
                                }
                            }
                        }
                        
                        // Luego, completar la auditoría
                        $resultado = $service->completarAuditoria(
                            $data['auditoria_id'],
                            $data['observaciones'] ?? '',
                            $user['id'],
                            $data['puntaje_auditado'] ?? null
                        );
                        echo json_encode($resultado);
                        break;

                    default:
                        http_response_code(400);
                        echo json_encode(['error' => 'Acción no válida']);
                }
            }
            break;

        default:
            http_response_code(405);
            echo json_encode(['error' => 'Método no permitido']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
