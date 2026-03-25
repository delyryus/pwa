<?php
/**
 * api/asignaciones.php - CRUD de asignaciones
 * ACTUALIZADO: Integración completa con OPERA PMS
 * ACTUALIZADO: Soporte para comentarios y fotos de limpieza
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', dirname(__DIR__) . '/logs/php_errors.log');

header('Content-Type: application/json; charset=utf-8');

$logsDir = dirname(__DIR__) . '/logs';
if (!is_dir($logsDir)) {
    @mkdir($logsDir, 0755, true);
}

$logFile = $logsDir . '/asignaciones.log';
@file_put_contents($logFile, 
    "\n=== " . date('Y-m-d H:i:s') . " ===\n" .
    "METHOD: " . $_SERVER['REQUEST_METHOD'] . "\n" .
    "INPUT: " . file_get_contents('php://input') . "\n",
    FILE_APPEND
);

require_once dirname(__DIR__) . '/includes/Auth.php';
require_once dirname(__DIR__) . '/includes/Database.php';
require_once dirname(__DIR__) . '/includes/Config.php';

$operaServiceFile = dirname(__DIR__) . '/includes/OperaService.php';
$operaService = null;
if (file_exists($operaServiceFile)) {
    require_once $operaServiceFile;
    $operaService = new OperaService();
}

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

$db = Database::getInstance();
$config = Config::getInstance();
$method = $_SERVER['REQUEST_METHOD'];
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

// ============================================
// INICIALIZACIÓN: Verificar que ruta_id existe
// ============================================
try {
    // Verificar si ruta_id existe en la tabla asignaciones
    $columns = $db->fetchAll("DESCRIBE asignaciones");
    $columnNames = array_column($columns, 'Field');
    $columnInfo = array_column($columns, null, 'Field');
    
    if (!in_array('ruta_id', $columnNames)) {
        @file_put_contents($logFile, "\n=== MIGRATION: Agregando columna ruta_id ===\n", FILE_APPEND);
        
        try {
            $db->execute(
                "ALTER TABLE asignaciones 
                 ADD COLUMN ruta_id VARCHAR(32) NULL DEFAULT NULL,
                 ADD KEY idx_ruta_id (ruta_id)"
            );
            @file_put_contents($logFile, "✓ Columna ruta_id creada exitosamente\n", FILE_APPEND);
        } catch (Exception $e) {
            @file_put_contents($logFile, "! Error al crear ruta_id (posiblemente ya existe): " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
    
    // Cambiar camarista_id para permitir NULL (para rutas sin camarista asignada)
    if (isset($columnInfo['camarista_id']) && $columnInfo['camarista_id']['Null'] === 'NO') {
        @file_put_contents($logFile, "\n=== MIGRATION: Cambiando camarista_id a nullable ===\n", FILE_APPEND);
        
        try {
            $db->execute(
                "ALTER TABLE asignaciones 
                 MODIFY COLUMN camarista_id INT NULL"
            );
            @file_put_contents($logFile, "✓ camarista_id ahora permite NULL\n", FILE_APPEND);
        } catch (Exception $e) {
            @file_put_contents($logFile, "! Error al modificar camarista_id: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
} catch (Exception $e) {
    @file_put_contents($logFile, "! Error al verificar estructura: " . $e->getMessage() . "\n", FILE_APPEND);
}

// ============================================
// GET - Listar asignaciones
// ============================================
if ($method === 'GET') {
    $fecha = isset($_GET['fecha']) ? $_GET['fecha'] : date('Y-m-d');
    $estado = isset($_GET['estado']) ? $_GET['estado'] : null;
    $camaristaId = isset($_GET['camarista_id']) ? $_GET['camarista_id'] : null;
    
    try {
        // Usar nuevas tablas: puntajes_codigo_habitacion + puntajes_tipo_limpieza
        // Sumar puntaje = puntaje_codigo + puntaje_tipo_limpieza
        $query = "SELECT a.id, a.camarista_id, a.habitacion, a.fecha, a.hora_inicio, a.hora_fin, 
                         a.tipo_limpieza, a.estado, a.notas, a.comentarios_internos, 
                         a.fotos_limpieza, a.comentario_camarista, a.hora_fin_real, a.hora_inicio_real,
                         a.prioridad, a.asignado_por, a.ruta_id, a.puntaje,
                         c.nombre, c.apellido, c.seccion,
                         tc.color as task_code_color, tc.icono as task_code_icono,
                         COALESCE(a.puntaje, 
                           COALESCE(pch.puntaje, 0) + COALESCE(ptl.puntaje, 0)
                         ) as total_puntaje
                  FROM asignaciones a
                  LEFT JOIN camaristas c ON a.camarista_id = c.id
                  LEFT JOIN task_codes tc ON tc.tipo_limpieza = a.tipo_limpieza AND tc.activo = 1
                  LEFT JOIN puntajes_codigo_habitacion pch ON pch.codigo_habitacion = a.habitacion AND pch.hotel_id = 1 AND pch.activo = 1
                  LEFT JOIN puntajes_tipo_limpieza ptl ON ptl.tipo_limpieza = a.tipo_limpieza AND ptl.hotel_id = 1 AND ptl.activo = 1
                  WHERE DATE(a.fecha) = ?";
        $params = [$fecha];
        
        // Verificar si el usuario puede ver comentarios internos (camarista o supervisor)
        $puedeVerComentarios = $auth->isSupervisor() || $auth->isAdmin() || $auth->isCamarista();
        if (!$puedeVerComentarios && isset($_GET['camarista_id'])) {
            $userData = $auth->getUser();
            if ($userData['id'] == $_GET['camarista_id']) {
                $puedeVerComentarios = true;
            }
        }
        
        if ($camaristaId !== null && $camaristaId !== '') {
            $query .= " AND a.camarista_id = ?";
            $params[] = $camaristaId;
        }
        
        if ($estado) {
            $query .= " AND a.estado = ?";
            $params[] = $estado;
        }
        
        $query .= " ORDER BY a.hora_inicio";
        
        $asignaciones = $db->fetchAll($query, $params);
        
        // Parsear fotos_limpieza si existe y ocultar comentarios internos si no puede verlos
        foreach ($asignaciones as &$a) {
            if (!empty($a['fotos_limpieza'])) {
                $a['fotos_limpieza'] = json_decode($a['fotos_limpieza'], true);
            } else {
                $a['fotos_limpieza'] = [];
            }
            
            // Ocultar comentarios internos si el usuario no tiene permisos
            if (!$puedeVerComentarios) {
                unset($a['comentarios_internos']);
            }
        }
        
        echo json_encode(['success' => true, 'asignaciones' => $asignaciones ?: []]);
    } catch (Exception $e) {
        @file_put_contents($logFile, "ERROR GET: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ============================================
// POST - Crear asignación
// ============================================
if ($method === 'POST' && !isset($input['action']) && !isset($input['_method'])) {
    $camaristaId = $input['camarista_id'] ?? null;
    $habitacion = $input['habitacion'] ?? '';
    $fecha = $input['fecha'] ?? date('Y-m-d');
    $horaInicio = $input['hora_inicio'] ?? '08:00';
    $horaFin = $input['hora_fin'] ?? '09:00';
    $tipoLimpieza = $input['tipo_limpieza'] ?? 'normal';
    $asignacionId = isset($input['id']) && !empty($input['id']) ? intval($input['id']) : null;
    
    @file_put_contents($logFile, "POST - asignacionId: " . ($asignacionId ? $asignacionId : 'NULL') . ", habitacion: $habitacion, camarista: $camaristaId\n", FILE_APPEND);
    
    if (!$habitacion) {
        echo json_encode(['success' => false, 'error' => 'Habitación requerida']);
        exit;
    }
    
    try {
        // Validar que la camarista esté activa SI se proporciona
        if ($camaristaId) {
            $camarista = $db->fetchOne("SELECT id, activo, nombre, apellido FROM camaristas WHERE id = ?", [$camaristaId]);
            
            if (!$camarista) {
                echo json_encode(['success' => false, 'error' => 'Camarista no encontrada']);
                exit;
            }
            
            if (!$camarista['activo']) {
                echo json_encode([
                    'success' => false, 
                    'error' => 'No se puede asignar a ' . trim($camarista['nombre'] . ' ' . $camarista['apellido']) . ' porque está deshabilitada'
                ]);
                exit;
            }
        }
        
        // VALIDAR SOLO SI ES CREACIÓN (no es actualización)
        // Cuando es actualización (asignacionId existe), estamos editando la asignación existente
        // Por eso no verificamos duplicado (la habitación ya estará asignada a ella misma)
        if (!$asignacionId) {
            $sqlHabAsignada = "SELECT id, camarista_id FROM asignaciones 
                              WHERE habitacion = ? 
                              AND fecha = ? 
                              AND estado NOT IN ('cancelada', 'rechazada', 'completada', 'supervisada')";
            $paramsHab = [$habitacion, $fecha];
            
            $habExistente = $db->fetchAll($sqlHabAsignada, $paramsHab);
            
            if (!empty($habExistente)) {
                echo json_encode([
                    'success' => false, 
                    'error' => 'La habitación ' . $habitacion . ' ya está asignada para hoy'
                ]);
                exit;
            }
        } else {
            @file_put_contents($logFile, "UPDATE MODE - saltando validación de duplicado habitacion\n", FILE_APPEND);
        }
        
        // PERMITIR: La misma camarista puede tener múltiples habitaciones asignadas simultáneamente
        // En housekeeping es normal que una persona limpie varios cuartos en paralelo durante el mismo horario
        
        if ($asignacionId) {
            $db->execute(
                "UPDATE asignaciones SET camarista_id = ?, hora_inicio = ?, hora_fin = ?, tipo_limpieza = ?, notas = ?, comentarios_internos = ? WHERE id = ?",
                [$camaristaId, $horaInicio, $horaFin, $tipoLimpieza, $input['notas'] ?? '', $input['comentarios_internos'] ?? '', $asignacionId]
            );
            
            if ($camaristaId) {
                enviarNotificacionNuevaTarea($camaristaId, $habitacion, $tipoLimpieza);
            }
            
            @file_put_contents($logFile, "UPDATED: ID $asignacionId - Hab $habitacion -> Camarista $camaristaId\n", FILE_APPEND);
            
            echo json_encode(['success' => true, 'message' => 'Asignación reasignada']);
        } else {
            $db->execute(
                "INSERT INTO asignaciones (camarista_id, habitacion, fecha, hora_inicio, hora_fin, tipo_limpieza, estado, comentarios_internos, ruta_id, fecha_creacion)
                 VALUES (?, ?, ?, ?, ?, ?, 'pendiente', ?, NULL, NOW())",
                [$camaristaId, $habitacion, $fecha, $horaInicio, $horaFin, $tipoLimpieza, $input['comentarios_internos'] ?? '']
            );
            
            if ($camaristaId) {
                enviarNotificacionNuevaTarea($camaristaId, $habitacion, $tipoLimpieza);
            }
            
            @file_put_contents($logFile, "CREATED: Hab $habitacion -> Camarista $camaristaId\n", FILE_APPEND);
            
            echo json_encode(['success' => true, 'message' => 'Asignación creada']);
        }
    } catch (Exception $e) {
        @file_put_contents($logFile, "ERROR UPDATE: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ============================================
// PUT - Actualizar estado
// ============================================
if ($method === 'POST' && (isset($input['action']) || isset($input['_method']))) {
    $action = $input['action'] ?? $input['_method'] ?? '';
    
    // NUEVA ACCIÓN: Completar con detalles (comentario y fotos)
    if ($action === 'complete_with_details') {
        $id = $input['id'] ?? null;
        $estado = isset($input['estado']) ? trim(strtolower($input['estado'])) : 'completada';
        $comentario = isset($input['comentario_camarista']) ? trim($input['comentario_camarista']) : '';
        $fotos = isset($input['fotos_limpieza']) ? $input['fotos_limpieza'] : [];
        
        @file_put_contents($logFile, "COMPLETE_WITH_DETAILS: ID=$id, Comentario=" . substr($comentario, 0, 50) . ", Fotos=" . count($fotos) . "\n", FILE_APPEND);
        
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'ID requerido']);
            exit;
        }
        
        try {
            $asignacion = $db->fetchAll("SELECT * FROM asignaciones WHERE id = ?", [$id]);
            $asignacion = $asignacion[0] ?? null;
            
            if (!$asignacion) {
                echo json_encode(['success' => false, 'error' => 'Asignación no encontrada']);
                exit;
            }
            
            $roomNumber = $asignacion['habitacion'];
            
            $db->execute(
                "UPDATE asignaciones 
                 SET estado = ?,
                     hora_fin_real = NOW(),
                     comentario_camarista = ?,
                     fotos_limpieza = ?
                 WHERE id = ?",
                [
                    $estado,
                    $comentario,
                    json_encode($fotos),
                    $id
                ]
            );
            
            // Integración OPERA
            $operaResult = null;
            if ($operaService && $operaService->isEnabled()) {
                $operaResult = $operaService->markAsClean($roomNumber);
                @file_put_contents($logFile, 
                    "OPERA CL: Room $roomNumber - " . ($operaResult['success'] ? 'OK' : 'FAIL: ' . $operaResult['message']) . "\n", 
                    FILE_APPEND
                );
            }
            
            $response = ['success' => true, 'message' => 'Tarea completada exitosamente'];
            if ($operaResult !== null) {
                $response['opera'] = ['attempted' => true, 'success' => $operaResult['success'], 'message' => $operaResult['message']];
            }
            
            echo json_encode($response);
        } catch (Exception $e) {
            @file_put_contents($logFile, "ERROR COMPLETE: " . $e->getMessage() . "\n", FILE_APPEND);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    if ($action === 'PUT' || $action === 'update_status') {
        $id = $input['id'] ?? null;
        $estado = isset($input['estado']) ? trim(strtolower($input['estado'])) : '';
        
        @file_put_contents($logFile, "UPDATE_STATUS: ID=$id, Estado=$estado\n", FILE_APPEND);
        
        if (!$id || !$estado) {
            echo json_encode(['success' => false, 'error' => 'ID y estado requeridos']);
            exit;
        }
    
        $estadosValidos = ['pendiente', 'en_progreso', 'completada', 'supervisada', 'rechazada', 'cancelada'];
        if (!in_array($estado, $estadosValidos)) {
            echo json_encode(['success' => false, 'error' => 'Estado no válido: ' . $estado]);
            exit;
        }
    
        try {
            $asignacion = $db->fetchAll("SELECT * FROM asignaciones WHERE id = ?", [$id]);
            $asignacion = $asignacion[0] ?? null;
            
            if (!$asignacion) {
                echo json_encode(['success' => false, 'error' => 'Asignación no encontrada']);
                exit;
            }
            
            $roomNumber = $asignacion['habitacion'];
            $estadoAnterior = trim(strtolower($asignacion['estado']));
            
            $updateFields = "estado = ?";
            $updateParams = [$estado];
            
            if ($estado === 'en_progreso' && $estadoAnterior === 'pendiente') {
                $updateFields .= ", hora_inicio_real = NOW()";
            }
            
            if ($estado === 'completada' && $estadoAnterior === 'en_progreso') {
                $updateFields .= ", hora_fin_real = NOW()";
            }
            
            $updateParams[] = $id;
            $db->execute("UPDATE asignaciones SET $updateFields WHERE id = ?", $updateParams);
            
            $operaResult = null;
            
            if ($operaService && $operaService->isEnabled()) {
                if ($estado === 'completada') {
                    $operaResult = $operaService->markAsClean($roomNumber);
                    @file_put_contents($logFile, 
                        "OPERA CL: Room $roomNumber - " . ($operaResult['success'] ? 'OK' : 'FAIL: ' . $operaResult['message']) . "\n", 
                        FILE_APPEND
                    );
                }
                
                if ($estado === 'supervisada') {
                    $operaResult = $operaService->markAsInspected($roomNumber);
                    @file_put_contents($logFile, 
                        "OPERA IP: Room $roomNumber - " . ($operaResult['success'] ? 'OK' : 'FAIL: ' . $operaResult['message']) . "\n", 
                        FILE_APPEND
                    );
                }
                
                if ($estado === 'rechazada') {
                    $operaResult = $operaService->markAsDirty($roomNumber);
                    @file_put_contents($logFile, 
                        "OPERA DI: Room $roomNumber - " . ($operaResult['success'] ? 'OK' : 'FAIL: ' . $operaResult['message']) . "\n", 
                        FILE_APPEND
                    );
                    
                    $db->execute(
                        "UPDATE asignaciones SET estado = 'pendiente', hora_inicio_real = NULL, hora_fin_real = NULL WHERE id = ?",
                        [$id]
                    );
                }
            }
            
            $response = [
                'success' => true, 
                'message' => 'Estado actualizado a: ' . $estado,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $estado
            ];
            
            if ($operaResult !== null) {
                $response['opera'] = [
                    'attempted' => true,
                    'success' => $operaResult['success'],
                    'message' => $operaResult['message']
                ];
            }
            
            echo json_encode($response);
            
        } catch (Exception $e) {
            file_put_contents($logFile, "ERROR UPDATE: " . $e->getMessage() . "\n", FILE_APPEND);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}

// ============================================
// ACCIONES DE RUTAS (nuevo sistema - TEMPORALMENTE DESHABILITADO)
// ============================================
// NOTA: Los endpoints de rutas están deshabilitados. 
// Obtener rutas de una fecha
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'rutas') {
    $fecha = isset($_GET['fecha']) ? $_GET['fecha'] : date('Y-m-d');
    
    try {
        // Debug: Verificar que la tabla tenga la columna ruta_id
        @file_put_contents($logFile, "\n=== GET RUTAS DEBUG ===\n", FILE_APPEND);
        @file_put_contents($logFile, "Fecha: $fecha\n", FILE_APPEND);
        
        // Obtener todas las rutas de la fecha (ruta_id NOT NULL)
        // Primero mover a GROUP BY solo ruta_id y que MySQL deduce el resto
        $query = "SELECT 
                a.ruta_id,
                MAX(a.camarista_id) as camarista_id,
                c.nombre as camarista_nombre,
                c.apellido as camarista_apellido,
                c.color,
                COUNT(*) as cantidad_habitaciones,
                GROUP_CONCAT(a.habitacion ORDER BY a.habitacion) as habitaciones,
                TIMEDIFF(MAX(a.hora_fin), MIN(a.hora_inicio)) as duracion,
                MIN(a.hora_inicio) as hora_inicio,
                MAX(a.hora_fin) as hora_fin
             FROM asignaciones a
             LEFT JOIN camaristas c ON a.camarista_id = c.id
             WHERE DATE(a.fecha) = ? AND a.ruta_id IS NOT NULL
             GROUP BY a.ruta_id
             ORDER BY a.ruta_id";
        
        @file_put_contents($logFile, "Query: " . $query . "\n", FILE_APPEND);
        
        $rutas = $db->fetchAll($query, [$fecha]);
        
        $rutasFormato = [];
        foreach ($rutas as $r) {
            // Calcular total de minutos
            $duracionStr = $r['duracion'] ?? '00:00:00';
            $duracionParts = explode(':', $duracionStr);
            $totalMinutos = (intval($duracionParts[0]) * 60) + intval($duracionParts[1]);
            
            $rutasFormato[] = [
                'ruta_id' => $r['ruta_id'],
                'camarista_id' => $r['camarista_id'],
                'camarista_nombre' => $r['camarista_id'] ? trim(($r['camarista_nombre'] ?? '') . ' ' . ($r['camarista_apellido'] ?? '')) : 'Sin asignar',
                'camarista_color' => $r['color'] ?? '#cccccc',
                'cantidad_habitaciones' => intval($r['cantidad_habitaciones']),
                'habitaciones' => $r['habitaciones'] ? explode(',', $r['habitaciones']) : [],
                'total_minutos' => $totalMinutos,
                'hora_inicio' => $r['hora_inicio'],
                'hora_fin' => $r['hora_fin']
            ];
        }
        
        echo json_encode(['success' => true, 'rutas' => $rutasFormato]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Asignar camarista a una ruta completa
if ($method === 'POST' && isset($input['action']) && $input['action'] === 'asignar_ruta') {
    $rutaId = $input['ruta_id'] ?? null;
    $camaristaId = $input['camarista_id'] ?? null;
    $fecha = $input['fecha'] ?? date('Y-m-d');
    
    if (!$rutaId || !$camaristaId) {
        echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
        exit;
    }
    
    try {
        // Validar que la camarista existe y está activa
        $camarista = $db->fetchOne("SELECT id, activo, nombre, apellido FROM camaristas WHERE id = ?", [$camaristaId]);
        
        if (!$camarista) {
            echo json_encode(['success' => false, 'error' => 'Camarista no encontrada']);
            exit;
        }
        
        if (!$camarista['activo']) {
            echo json_encode(['success' => false, 'error' => 'Camarista inactiva']);
            exit;
        }
        
        // Actualizar todas las asignaciones de la ruta
        $db->execute(
            "UPDATE asignaciones SET camarista_id = ? WHERE ruta_id = ? AND fecha = ?",
            [$camaristaId, $rutaId, $fecha]
        );
        
        $asignacionesActualizadas = $db->fetchOne(
            "SELECT COUNT(*) as total FROM asignaciones WHERE ruta_id = ? AND fecha = ?",
            [$rutaId, $fecha]
        );
        
        // Enviar notificación a la camarista via polling
        $cantidadAsignaciones = intval($asignacionesActualizadas['total'] ?? 0);
        $notificationPayload = [
            'type' => 'route_assignment',
            'camarista_id' => (int)$camaristaId,
            'title' => '🚀 Nueva Hoja de Ruta Asignada',
            'body' => $cantidadAsignaciones . ' habitación(es) en la ruta ' . $rutaId,
            'data' => [
                'type' => 'route_assignment',
                'ruta_id' => $rutaId,
                'cantidad_habitaciones' => $cantidadAsignaciones,
                'fecha' => $fecha,
                'url' => '/mis_tareas.php'
            ]
        ];
        
        $notifDir = dirname(dirname(__FILE__)) . '/temp/notifications';
        if (!is_dir($notifDir)) {
            mkdir($notifDir, 0755, true);
        }
        
        $notifFile = $notifDir . '/camarista_' . (int)$camaristaId . '.json';
        $existingNotifications = [];
        if (file_exists($notifFile)) {
            $existingContent = json_decode(file_get_contents($notifFile), true);
            if (is_array($existingContent)) {
                $existingNotifications = $existingContent;
            }
        }
        
        $existingNotifications[] = $notificationPayload;
        file_put_contents($notifFile, json_encode($existingNotifications, JSON_UNESCAPED_UNICODE));
        
        @file_put_contents($logFile, 
            "RUTA ASIGNADA: " . $rutaId . " -> Camarista " . $camaristaId . " (" . $camarista['nombre'] . ")\n", 
            FILE_APPEND
        );
        
        echo json_encode([
            'success' => true, 
            'message' => 'Ruta asignada a ' . trim($camarista['nombre'] . ' ' . $camarista['apellido']),
            'asignaciones_actualizadas' => $cantidadAsignaciones
        ]);
    } catch (Exception $e) {
        @file_put_contents($logFile, "ERROR ASIGNAR RUTA: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Mover habitación entre rutas
if ($method === 'POST' && isset($input['action']) && $input['action'] === 'mover_habitacion') {
    $asignacionId = $input['id'] ?? null;
    $rutaNueva = $input['ruta_id_nueva'] ?? null;
    $fecha = $input['fecha'] ?? date('Y-m-d');
    
    if (!$asignacionId || !$rutaNueva) {
        echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
        exit;
    }
    
    try {
        // Obtener la asignación actual
        $asignacion = $db->fetchOne(
            "SELECT * FROM asignaciones WHERE id = ? AND fecha = ?",
            [$asignacionId, $fecha]
        );
        
        if (!$asignacion) {
            echo json_encode(['success' => false, 'error' => 'Asignación no encontrada']);
            exit;
        }
        
        $rutaAnterior = $asignacion['ruta_id'];
        $habitacion = $asignacion['habitacion'];
        
        // Obtener camarista de la ruta nueva (si existe)
        $rutaNuevaInfo = $db->fetchOne(
            "SELECT DISTINCT camarista_id FROM asignaciones WHERE ruta_id = ? AND fecha = ? LIMIT 1",
            [$rutaNueva, $fecha]
        );
        
        $camaristaAsignar = $rutaNuevaInfo ? $rutaNuevaInfo['camarista_id'] : null;
        
        // Actualizar la asignación
        $db->execute(
            "UPDATE asignaciones SET ruta_id = ?, camarista_id = ? WHERE id = ?",
            [$rutaNueva, $camaristaAsignar, $asignacionId]
        );
        
        @file_put_contents($logFile, 
            "HABITACION MOVIDA: Hab $habitacion de Ruta " . ($rutaAnterior ?? 'NULL') . " a Ruta $rutaNueva\n", 
            FILE_APPEND
        );
        
        echo json_encode([
            'success' => true,
            'message' => 'Habitación ' . $habitacion . ' movida',
            'ruta_anterior' => $rutaAnterior,
            'ruta_nueva' => $rutaNueva,
            'camarista_asignada' => $camaristaAsignar
        ]);
    } catch (Exception $e) {
        @file_put_contents($logFile, "ERROR MOVER HABITACION: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Cambiar camarista de una ruta
if ($method === 'POST' && isset($input['action']) && $input['action'] === 'cambiar_camarista_ruta') {
    $rutaId = $input['ruta_id'] ?? null;
    $camaristaIdNueva = $input['camarista_id_nueva'] ?? null;
    $fecha = $input['fecha'] ?? date('Y-m-d');
    
    if (!$rutaId || !$camaristaIdNueva) {
        echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
        exit;
    }
    
    try {
        // Validar camarista
        $camarista = $db->fetchOne("SELECT id, activo FROM camaristas WHERE id = ?", [$camaristaIdNueva]);
        
        if (!$camarista || !$camarista['activo']) {
            echo json_encode(['success' => false, 'error' => 'Camarista no válida']);
            exit;
        }
        
        // Actualizar ruta
        $db->execute(
            "UPDATE asignaciones SET camarista_id = ? WHERE ruta_id = ? AND fecha = ?",
            [$camaristaIdNueva, $rutaId, $fecha]
        );
        
        @file_put_contents($logFile, 
            "CAMARISTA RUTA CAMBIADA: Ruta $rutaId -> Camarista $camaristaIdNueva\n", 
            FILE_APPEND
        );
        
        echo json_encode(['success' => true, 'message' => 'Camarista actualizado']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Crear múltiples asignaciones personalizadas (modal de asignación personalizada)
if ($method === 'POST' && isset($input['action']) && $input['action'] === 'asignacion_personalizada') {
    $habitaciones = $input['habitaciones'] ?? [];
    $camaristaId = $input['camarista_id'] ?? null;
    $tipoLimpieza = $input['tipo_limpieza'] ?? 'normal';
    $horaInicio = $input['hora_inicio'] ?? '08:00';
    $horaFin = $input['hora_fin'] ?? '09:00';
    $fecha = $input['fecha'] ?? date('Y-m-d');
    
    @file_put_contents($logFile, 
        "\n=== ASIGNACION_PERSONALIZADA ===\n" .
        "Habitaciones: " . json_encode($habitaciones) . "\n" .
        "Camarista: " . ($camaristaId ?? 'NULL') . "\n" .
        "Tipo: $tipoLimpieza, Hora base: $horaInicio\n",
        FILE_APPEND
    );
    
    if (empty($habitaciones)) {
        echo json_encode(['success' => false, 'error' => 'Debe seleccionar al menos una habitación']);
        exit;
    }
    
    if (!$tipoLimpieza || !$horaInicio) {
        echo json_encode(['success' => false, 'error' => 'Tipo de limpieza y hora de inicio son requeridos']);
        exit;
    }
    
    try {
        // Determinar duración por tipo de limpieza (en minutos)
        $duracionMinutos = [
            'normal'  => 25,   // Limpieza normal: 25 min
            'salida'  => 30,   // Checkout: 30 min
            'express' => 15,   // Express: 15 min
            'profunda' => 45   // Profunda: 45 min
        ][$tipoLimpieza] ?? 30;
        
        @file_put_contents($logFile, "Duración por habitación: $duracionMinutos minutos\n", FILE_APPEND);
        
        $creadas = 0;
        $duplicadas = 0;
        $errores = [];
        $rutaId = null;
        
        // Si no hay camarista, crear una ruta
        if (!$camaristaId) {
            $rutaId = 'RUTA_' . uniqid() . '_' . time();
            @file_put_contents($logFile, "Creando ruta: $rutaId\n", FILE_APPEND);
        }
        
        // Validar camarista si existe
        if ($camaristaId) {
            $camarista = $db->fetchOne("SELECT id, activo FROM camaristas WHERE id = ?", [$camaristaId]);
            if (!$camarista) {
                echo json_encode(['success' => false, 'error' => 'Camarista no encontrada']);
                exit;
            }
            if (!$camarista['activo']) {
                echo json_encode(['success' => false, 'error' => 'La camarista está deshabilitada']);
                exit;
            }
        }
        
        // Convertir hora inicio a minutos desde medianoche
        list($horas, $minutos) = explode(':', $horaInicio);
        $minutosDesdeInicio = intval($horas) * 60 + intval($minutos);
        
        // Iterar sobre cada habitación con horarios distribuidos
        foreach ($habitaciones as $indice => $habitacion) {
            $habitacion = trim($habitacion);
            
            if (empty($habitacion)) {
                continue;
            }
            
            // Validar que no esté ya asignada
            $yaAsignada = $db->fetchOne(
                "SELECT id FROM asignaciones 
                 WHERE habitacion = ? 
                 AND fecha = ? 
                 AND estado NOT IN ('cancelada', 'rechazada', 'completada', 'supervisada')",
                [$habitacion, $fecha]
            );
            
            if ($yaAsignada) {
                $duplicadas++;
                $errores[] = "Hab. $habitacion ya está asignada";
                continue;
            }
            
            // Calcular horarios distribuidos
            $minutosInicioAsignacion = $minutosDesdeInicio + ($indice * $duracionMinutos);
            $minutosFinAsignacion = $minutosInicioAsignacion + $duracionMinutos;
            
            // Convertir minutos a HH:MM
            $horaInicioAsignacion = sprintf('%02d:%02d', intdiv($minutosInicioAsignacion, 60) % 24, $minutosInicioAsignacion % 60);
            $horaFinAsignacion = sprintf('%02d:%02d', intdiv($minutosFinAsignacion, 60) % 24, $minutosFinAsignacion % 60);
            
            // Crear la asignación
            try {
                $db->execute(
                    "INSERT INTO asignaciones 
                     (camarista_id, habitacion, fecha, hora_inicio, hora_fin, tipo_limpieza, estado, ruta_id, fecha_creacion)
                     VALUES (?, ?, ?, ?, ?, ?, 'pendiente', ?, NOW())",
                    [$camaristaId, $habitacion, $fecha, $horaInicioAsignacion, $horaFinAsignacion, $tipoLimpieza, $rutaId]
                );
                
                $creadas++;
                
                // Enviar notificación si hay camarista asignada
                if ($camaristaId) {
                    enviarNotificacionNuevaTarea($camaristaId, $habitacion, $tipoLimpieza);
                }
                
                @file_put_contents($logFile, 
                    "  ✓ Hab. $habitacion -> $horaInicioAsignacion-$horaFinAsignacion (" . ($camaristaId ? "Camarista $camaristaId" : "Ruta $rutaId") . ")\n",
                    FILE_APPEND
                );
            } catch (Exception $e) {
                $errores[] = "Hab. $habitacion: " . $e->getMessage();
                @file_put_contents($logFile, 
                    "  ✗ Hab. $habitacion - ERROR: " . $e->getMessage() . "\n",
                    FILE_APPEND
                );
            }
        }
        
        // Respuesta final
        $respuesta = [
            'success' => $creadas > 0,
            'creadas' => $creadas,
            'duplicadas' => $duplicadas,
            'total_procesadas' => $creadas + $duplicadas,
            'duracion_minutos' => $duracionMinutos
        ];
        
        if (!empty($errores)) {
            $respuesta['errores'] = $errores;
            $respuesta['message'] = "$creadas asignadas. " . implode("; ", array_slice($errores, 0, 3));
        } else {
            $respuesta['message'] = "$creadas habitaciones asignadas exitosamente ({$duracionMinutos} min c/u)";
        }
        
        if ($rutaId) {
            $respuesta['ruta_id'] = $rutaId;
            $respuesta['message'] .= " (Ruta: $rutaId)";
        }
        
        echo json_encode($respuesta);
    } catch (Exception $e) {
        @file_put_contents($logFile, "ERROR ASIGNACION_PERSONALIZADA: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ============================================
// DELETE - Eliminar asignación
// ============================================
if ($method === 'POST' && isset($input['action']) && $input['action'] === 'delete') {
    $id = $input['id'] ?? null;
    
    if (!$id) {
        echo json_encode(['success' => false, 'error' => 'ID requerido']);
        exit;
    }
    
    try {
        $db->execute("DELETE FROM asignaciones WHERE id = ?", [$id]);
        @file_put_contents($logFile, "DELETED: ID=$id\n", FILE_APPEND);
        echo json_encode(['success' => true, 'message' => 'Asignación eliminada']);
    } catch (Exception $e) {
        @file_put_contents($logFile, "ERROR DELETE: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Acción no válida']);

// ============================================
// FUNCIONES AUXILIARES
// ============================================
function enviarNotificacionNuevaTarea($camaristaId, $habitacion, $tipoLimpieza = 'normal') {
    try {
        $pushFile = dirname(__DIR__) . '/includes/PushNotification.php';
        if (!file_exists($pushFile)) {
            return;
        }
        
        require_once $pushFile;
        
        $tipoLabel = [
            'normal' => 'Limpieza',
            'salida' => 'Checkout',
            'checkout' => 'Checkout',
            'profunda' => 'Limpieza Profunda',
            'express' => 'Express'
        ][$tipoLimpieza] ?? ucfirst($tipoLimpieza);
        
        $push = new PushNotification();
        $push->sendToCamarista(
            $camaristaId,
            '🛎️ Nueva Tarea',
            "Hab. {$habitacion} - {$tipoLabel}",
            [
                'type' => 'task_assigned',
                'habitacion' => $habitacion,
                'tipo_limpieza' => $tipoLimpieza,
                'url' => '/mis_tareas.php',
                'tag' => 'task-' . $habitacion,
                'requireInteraction' => true
            ]
        );
    } catch (Exception $e) {
        error_log('[Push] Error enviando notificación: ' . $e->getMessage());
    }
}