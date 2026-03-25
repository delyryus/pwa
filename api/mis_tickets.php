<?php
/**
 * api/mis_tickets.php - API para técnicos de mantenimiento
 * Maneja listado y actualización de tickets asignados
 * 
 * CORREGIDO: Busca en room_maintenance (donde se guardan los tickets)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'No autenticado'));
    exit;
}

$db = Database::getInstance();
$user = $auth->getUser();

// Verificar que sea técnico de mantenimiento
if (!$auth->isMantenimiento()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Acceso denegado'));
    exit;
}

// Obtener técnico asociado (crear si no existe)
$tecnico = $db->fetchOne(
    "SELECT * FROM tecnicos_mantenimiento WHERE usuario_id = ? AND activo = 1",
    array($user['id'])
);

// Si no existe, crear automáticamente
if (!$tecnico) {
    $db->execute(
        "INSERT INTO tecnicos_mantenimiento (usuario_id, nombre, apellido, email, hotel_id, activo) 
         VALUES (?, ?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE activo = 1",
        array($user['id'], $user['nombre'], $user['apellido'], $user['email'], $user['hotel_id'] ?: 1)
    );
    
    // Volver a obtener
    $tecnico = $db->fetchOne(
        "SELECT * FROM tecnicos_mantenimiento WHERE usuario_id = ? AND activo = 1",
        array($user['id'])
    );
}

if (!$tecnico) {
    echo json_encode(array('success' => false, 'error' => 'No se pudo crear perfil de técnico'));
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

// GET - Listar tickets del técnico
if ($method === 'GET') {
    $fecha = isset($_GET['fecha']) ? $_GET['fecha'] : date('Y-m-d');
    
    try {
        // Buscar en room_maintenance (donde maintenance_action.php guarda los tickets)
        $tickets = $db->fetchAll(
            "SELECT rm.*, 
                    cm.descripcion as codigo_descripcion,
                    cm.categoria as codigo_categoria
             FROM room_maintenance rm
             LEFT JOIN codigos_mantenimiento cm ON rm.reason_code = cm.codigo
             WHERE rm.tecnico_id = ?
             ORDER BY 
                CASE rm.status 
                    WHEN 'IN_PROGRESS' THEN 0 
                    WHEN 'UNRESOLVED' THEN 1 
                    ELSE 2 
                END,
                CASE rm.prioridad_texto 
                    WHEN 'URGENTE' THEN 0 
                    WHEN 'ALTA' THEN 1 
                    WHEN 'MEDIA' THEN 2 
                    ELSE 3 
                END,
                rm.reported_time DESC",
            array($tecnico['id'])
        );
        
        // Formatear tickets (mapear campos de room_maintenance a formato esperado)
        $ticketsFormateados = array();
        foreach ($tickets as $t) {
            // Mapear status de room_maintenance a estado del frontend
            $estadoMapeado = 'pendiente';
            if ($t['status'] === 'IN_PROGRESS') {
                $estadoMapeado = 'en_progreso';
            } elseif ($t['status'] === 'RESOLVED') {
                $estadoMapeado = 'completado';
            } elseif ($t['status'] === 'UNRESOLVED') {
                $estadoMapeado = 'pendiente';
            }
            
            $ticketsFormateados[] = array(
                'id' => $t['id'],
                'habitacion' => $t['room_number'],
                'codigo' => $t['reason_code'],
                'codigo_descripcion' => $t['codigo_descripcion'],
                'descripcion' => $t['description'],
                'prioridad' => isset($t['prioridad_texto']) ? $t['prioridad_texto'] : 'MEDIA',
                'estado' => $estadoMapeado,
                'fecha_creacion' => $t['reported_time'],
                'hora_inicio_real' => isset($t['hora_inicio_real']) ? $t['hora_inicio_real'] : null,
                'hora_fin_real' => isset($t['hora_fin_real']) ? $t['hora_fin_real'] : null,
                'notas_tecnico' => $t['notes'],
                'comentario_tecnico' => isset($t['comentario_tecnico']) ? $t['comentario_tecnico'] : null,
                'costo_reparacion' => isset($t['cost']) ? floatval($t['cost']) : 0,
                'foto_problema' => isset($t['foto_problema']) ? $t['foto_problema'] : null,
                'fotos_reparacion' => isset($t['fotos_reparacion']) ? json_decode($t['fotos_reparacion'], true) : array()
            );
        }
        
        echo json_encode(array(
            'success' => true,
            'tickets' => $ticketsFormateados,
            'fecha' => $fecha,
            'tecnico_id' => $tecnico['id']
        ));
        
    } catch (Exception $e) {
        echo json_encode(array('success' => false, 'error' => $e->getMessage()));
    }
    exit;
}

// POST - Acciones sobre tickets
if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        echo json_encode(array('success' => false, 'error' => 'Datos inválidos'));
        exit;
    }
    
    $action = isset($input['action']) ? $input['action'] : '';
    $ticketId = isset($input['id']) ? intval($input['id']) : 0;
    
    if (!$ticketId) {
        echo json_encode(array('success' => false, 'error' => 'ID de ticket requerido'));
        exit;
    }
    
    // Verificar que el ticket pertenezca al técnico (buscar en room_maintenance)
    $ticket = $db->fetchOne(
        "SELECT * FROM room_maintenance WHERE id = ? AND tecnico_id = ?",
        array($ticketId, $tecnico['id'])
    );
    
    if (!$ticket) {
        echo json_encode(array('success' => false, 'error' => 'Ticket no encontrado o no asignado a este técnico'));
        exit;
    }
    
    try {
        // ACTUALIZAR ESTADO
        if ($action === 'update_status') {
            $estado = isset($input['estado']) ? $input['estado'] : '';
            
            // Mapear estado del frontend a status de room_maintenance
            $statusMap = array(
                'pendiente' => 'UNRESOLVED',
                'en_progreso' => 'IN_PROGRESS',
                'completado' => 'RESOLVED',
                'cancelado' => 'CANCELLED'
            );
            
            if (!isset($statusMap[$estado])) {
                echo json_encode(array('success' => false, 'error' => 'Estado no válido'));
                exit;
            }
            
            $nuevoStatus = $statusMap[$estado];
            
            // Si inicia trabajo, registrar hora
            if ($estado === 'en_progreso') {
                $db->execute(
                    "UPDATE room_maintenance SET status = ?, hora_inicio_real = NOW() WHERE id = ?",
                    array($nuevoStatus, $ticketId)
                );
            }
            // Si completa, registrar hora fin
            elseif ($estado === 'completado') {
                $db->execute(
                    "UPDATE room_maintenance SET status = ?, resolved_time = NOW(), hora_fin_real = NOW(), resolved_by = ? WHERE id = ?",
                    array($nuevoStatus, $tecnico['nombre'], $ticketId)
                );
            }
            else {
                $db->execute(
                    "UPDATE room_maintenance SET status = ? WHERE id = ?",
                    array($nuevoStatus, $ticketId)
                );
            }
            
            echo json_encode(array(
                'success' => true,
                'message' => 'Estado actualizado',
                'nuevo_estado' => $estado
            ));
            exit;
        }
        
        // COMPLETAR CON DETALLES (comentario, costo, fotos)
        if ($action === 'complete_with_details') {
            $comentario = isset($input['comentario']) ? trim($input['comentario']) : '';
            $costo = isset($input['costo']) ? floatval($input['costo']) : 0;
            $fotos = isset($input['fotos']) ? $input['fotos'] : array();
            
            $db->execute(
                "UPDATE room_maintenance 
                 SET status = 'RESOLVED',
                     resolved_time = NOW(),
                     hora_fin_real = NOW(),
                     resolved_by = ?,
                     notes = ?,
                     cost = ?,
                     comentario_tecnico = ?,
                     fotos_reparacion = ?
                 WHERE id = ?",
                array(
                    $tecnico['nombre'],
                    $comentario,
                    $costo,
                    $comentario,
                    json_encode($fotos),
                    $ticketId
                )
            );
            
            echo json_encode(array(
                'success' => true,
                'message' => 'Ticket completado exitosamente'
            ));
            exit;
        }
        
        echo json_encode(array('success' => false, 'error' => 'Acción no válida'));
        
    } catch (Exception $e) {
        echo json_encode(array('success' => false, 'error' => $e->getMessage()));
    }
    exit;
}

echo json_encode(array('success' => false, 'error' => 'Método no permitido'));