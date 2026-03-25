<?php
/**
 * api/guardar_inspeccion.php - Guardar inspección de calidad
 * MODIFICADO: Reasignación automática cuando se rechaza una inspección
 */

// DEBUG - Mostrar errores
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Evitar cualquier output antes del JSON
ob_start();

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

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    echo json_encode(array('success' => false, 'error' => 'Datos inválidos'));
    exit;
}

$habitacion = isset($data['habitacion']) ? trim($data['habitacion']) : '';
$camaristaId = isset($data['camarista_id']) ? $data['camarista_id'] : null;
$asignacionId = isset($data['asignacion_id']) ? $data['asignacion_id'] : null;
$puntuacion = isset($data['puntuacion']) ? intval($data['puntuacion']) : 100;
$resultado = isset($data['resultado']) ? $data['resultado'] : 'APROBADA';
$problemas = isset($data['problemas']) && is_array($data['problemas']) ? $data['problemas'] : array();
$observaciones = isset($data['observaciones']) ? trim($data['observaciones']) : '';
$requiereReentrenamiento = isset($data['requiere_reentrenamiento']) ? intval($data['requiere_reentrenamiento']) : 0;

if (!$habitacion) {
    echo json_encode(array('success' => false, 'error' => 'Habitación es requerida'));
    exit;
}

// Si no viene asignacion_id, buscar asignación relacionada (si existe)
$asignacionOriginal = null;
if (!$asignacionId && $camaristaId) {
    $asignacionOriginal = $db->fetchOne(
        "SELECT * FROM asignaciones 
         WHERE habitacion = ? 
         AND camarista_id = ?
         AND fecha = CURDATE()
         AND estado IN ('completada', 'en_progreso')
         ORDER BY id DESC LIMIT 1",
        array($habitacion, $camaristaId)
    );
    if ($asignacionOriginal) {
        $asignacionId = $asignacionOriginal['id'];
    }
} elseif ($asignacionId) {
    // Obtener datos de la asignación original
    $asignacionOriginal = $db->fetchOne(
        "SELECT * FROM asignaciones WHERE id = ?",
        array($asignacionId)
    );
}

$problemasStr = implode(',', $problemas);

try {
    // Guardar la inspección
    $db->execute(
        "INSERT INTO inspecciones_calidad 
         (asignacion_id, habitacion, camarista_id, inspector, fecha_inspeccion, 
          resultado, puntuacion, observaciones, problemas_encontrados, requiere_reentrenamiento) 
         VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)",
        array(
            $asignacionId,
            $habitacion,
            $camaristaId,
            $user['nombre'],
            $resultado,
            $puntuacion,
            $observaciones,
            $problemasStr,
            $requiereReentrenamiento
        )
    );
    
    // Obtener ID insertado
    $inspeccionId = null;
    if (method_exists($db, 'lastInsertId')) {
        $inspeccionId = $db->lastInsertId();
    } elseif (method_exists($db, 'getLastInsertId')) {
        $inspeccionId = $db->getLastInsertId();
    } elseif (method_exists($db, 'insertId')) {
        $inspeccionId = $db->insertId();
    } else {
        $result = $db->fetchOne("SELECT LAST_INSERT_ID() as id");
        $inspeccionId = $result ? $result['id'] : null;
    }
    
    // ========================================
    // SI ES RECHAZADA: REASIGNAR AUTOMÁTICAMENTE
    // ========================================
    $nuevaAsignacionId = null;
    if ($resultado === 'RECHAZADA' && $asignacionOriginal && $camaristaId) {
        
        try {
            // 1. Marcar la asignación original como rechazada
            $db->execute(
                "UPDATE asignaciones SET estado = 'rechazada' WHERE id = ?",
                array($asignacionId)
            );
        } catch (Exception $e) {
            error_log('[Inspeccion] Error marcando asignación como rechazada: ' . $e->getMessage());
        }
        
        try {
            // 2. Crear nueva asignación para la misma camarista
            $tipoLimpieza = isset($asignacionOriginal['tipo_limpieza']) ? $asignacionOriginal['tipo_limpieza'] : 'normal';
            $hotelId = isset($asignacionOriginal['hotel_id']) ? $asignacionOriginal['hotel_id'] : 1;
            
            // Buscar la última asignación de esta camarista para hoy (para no superponer)
            $ultimaAsignacion = $db->fetchOne(
                "SELECT hora_fin FROM asignaciones 
                 WHERE camarista_id = ? 
                 AND fecha = CURDATE() 
                 AND estado IN ('pendiente', 'en_progreso')
                 ORDER BY hora_fin DESC 
                 LIMIT 1",
                array($camaristaId)
            );
            
            // Si hay asignaciones pendientes, comenzar después de la última
            if ($ultimaAsignacion && !empty($ultimaAsignacion['hora_fin'])) {
                $nuevaHoraInicio = date('H:i:s', strtotime($ultimaAsignacion['hora_fin']));
            } else {
                // Si no hay pendientes, usar hora actual
                $nuevaHoraInicio = date('H:i:s');
            }
            
            // Duración de 30 minutos para reasignación (corrección rápida)
            $nuevaHoraFin = date('H:i:s', strtotime($nuevaHoraInicio . ' +30 minutes'));
            
            $db->execute(
                "INSERT INTO asignaciones 
                 (camarista_id, habitacion, hotel_id, fecha, hora_inicio, hora_fin, 
                  tipo_limpieza, prioridad, estado, notas, asignado_por, fecha_creacion) 
                 VALUES (?, ?, ?, CURDATE(), ?, ?, ?, 1, 'pendiente', ?, ?, NOW())",
                array(
                    $camaristaId,
                    $habitacion,
                    $hotelId,
                    $nuevaHoraInicio,
                    $nuevaHoraFin,
                    $tipoLimpieza,
                    'REASIGNACIÓN: Inspección rechazada (Puntuación: ' . $puntuacion . '). ' . $observaciones,
                    $user['id']
                )
            );
            
            // Obtener ID de nueva asignación
            if (method_exists($db, 'lastInsertId')) {
                $nuevaAsignacionId = $db->lastInsertId();
            } else {
                $result = $db->fetchOne("SELECT LAST_INSERT_ID() as id");
                $nuevaAsignacionId = $result ? $result['id'] : null;
            }
        } catch (Exception $e) {
            error_log('[Inspeccion] Error creando reasignación: ' . $e->getMessage());
        }
        
        // 3. Actualizar estado en OPERA a DI (Dirty) - no crítico
        try {
            actualizarEstadoOpera($habitacion, 'DI');
        } catch (Exception $e) {
            error_log('[Inspeccion] Error actualizando OPERA: ' . $e->getMessage());
        }
        
        // 4. Enviar notificación de reasignación - DESHABILITADO temporalmente
        // try {
        //     enviarNotificacionReasignacion($camaristaId, $habitacion, $puntuacion, $observaciones);
        // } catch (Exception $e) {
        //     error_log('[Inspeccion] Error enviando notificación: ' . $e->getMessage());
        // }
        
    } elseif ($resultado === 'APROBADA' && $asignacionId) {
        try {
            // Marcar la asignación como supervisada
            $db->execute(
                "UPDATE asignaciones SET estado = 'supervisada' WHERE id = ?",
                array($asignacionId)
            );
        } catch (Exception $e) {
            error_log('[Inspeccion] Error marcando como supervisada: ' . $e->getMessage());
        }
        
        // Actualizar estado en OPERA a IP (Inspected) - no crítico
        try {
            actualizarEstadoOpera($habitacion, 'IP');
        } catch (Exception $e) {
            error_log('[Inspeccion] Error actualizando OPERA: ' . $e->getMessage());
        }
        
        // Enviar notificación de aprobación - DESHABILITADO temporalmente
        // if ($camaristaId) {
        //     try {
        //         enviarNotificacionInspeccion($camaristaId, $habitacion, $resultado, $puntuacion);
        //     } catch (Exception $e) {
        //         error_log('[Inspeccion] Error enviando notificación: ' . $e->getMessage());
        //     }
        // }
    }
    
    $response = array(
        'success' => true,
        'message' => 'Inspección guardada correctamente',
        'inspeccion_id' => $inspeccionId,
        'resultado' => $resultado
    );
    
    if ($nuevaAsignacionId) {
        $response['reasignacion'] = array(
            'mensaje' => 'Habitación reasignada automáticamente a la camarista',
            'nueva_asignacion_id' => $nuevaAsignacionId
        );
    }
    
    // Limpiar cualquier output previo
    ob_end_clean();
    echo json_encode($response);
    exit;
    
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(array(
        'success' => false,
        'error' => 'Error al guardar: ' . $e->getMessage()
    ));
    exit;
}

// ============================================
// FUNCIÓN PARA ACTUALIZAR ESTADO EN OPERA
// ============================================

function actualizarEstadoOpera($habitacion, $estado) {
    try {
        $operaServiceFile = dirname(__DIR__) . '/includes/OperaService.php';
        if (!file_exists($operaServiceFile)) {
            return false;
        }
        
        require_once $operaServiceFile;
        $operaService = new OperaService();
        
        if (!$operaService->isEnabled()) {
            return false;
        }
        
        if ($estado === 'IP') {
            return $operaService->markAsInspected($habitacion);
        } elseif ($estado === 'DI') {
            return $operaService->markAsDirty($habitacion);
        }
        
        return false;
    } catch (Exception $e) {
        error_log('[OPERA] Error actualizando estado: ' . $e->getMessage());
        return false;
    }
}

// ============================================
// FUNCIÓN PARA ENVIAR NOTIFICACIÓN DE REASIGNACIÓN
// ============================================

function enviarNotificacionReasignacion($camaristaId, $habitacion, $puntuacion, $observaciones) {
    try {
        $pushFile = dirname(__DIR__) . '/includes/PushNotification.php';
        if (!file_exists($pushFile)) {
            return;
        }
        
        require_once $pushFile;
        
        $titulo = "🔄 Reasignación - Hab. {$habitacion}";
        $mensaje = "Inspección rechazada (Puntuación: {$puntuacion}/100). La habitación ha sido reasignada para corrección.";
        
        $push = new PushNotification();
        $push->sendToCamarista(
            $camaristaId,
            $titulo,
            $mensaje,
            [
                'type' => 'task_reassigned',
                'habitacion' => $habitacion,
                'puntuacion' => $puntuacion,
                'url' => '/mis_tareas.php',
                'tag' => 'reassign-' . $habitacion,
                'requireInteraction' => true
            ]
        );
    } catch (Exception $e) {
        error_log('[Push] Error enviando notificación de reasignación: ' . $e->getMessage());
    }
}

// ============================================
// FUNCIÓN PARA ENVIAR NOTIFICACIÓN DE INSPECCIÓN
// ============================================

function enviarNotificacionInspeccion($camaristaId, $habitacion, $resultado, $puntuacion) {
    try {
        $pushFile = dirname(__DIR__) . '/includes/PushNotification.php';
        if (!file_exists($pushFile)) {
            return;
        }
        
        require_once $pushFile;
        
        $emoji = '✅';
        $titulo = "{$emoji} Inspección Aprobada";
        $mensaje = "Hab. {$habitacion} - Puntuación: {$puntuacion}/100 ¡Buen trabajo!";
        
        $push = new PushNotification();
        $push->sendToCamarista(
            $camaristaId,
            $titulo,
            $mensaje,
            [
                'type' => 'inspection_result',
                'habitacion' => $habitacion,
                'resultado' => $resultado,
                'puntuacion' => $puntuacion,
                'url' => '/mis_tareas.php',
                'tag' => 'inspection-' . $habitacion,
                'requireInteraction' => false
            ]
        );
    } catch (Exception $e) {
        error_log('[Push] Error enviando notificación de inspección: ' . $e->getMessage());
    }
}