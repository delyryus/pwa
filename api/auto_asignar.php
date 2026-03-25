<?php
/**
 * auto_asignar.php - Auto-asignación inteligente usando Config y OPERA
 */

error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

// Registrar todos los errores en un log
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    $logFile = dirname(__DIR__) . '/logs/auto_asignar_errors.log';
    @file_put_contents($logFile, 
        "[" . date('Y-m-d H:i:s') . "] ERROR $errno: $errstr (en $errfile:$errline)\n",
        FILE_APPEND
    );
    return false;
});

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isSupervisor() && !$auth->isAdmin())) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$db = Database::getInstance();
$config = Config::getInstance();

// IMPORTANTE: Verificar que la columna puntaje existe en asignaciones
// Si no existe, agregarla automáticamente
try {
    $checkColumn = $db->fetchOne(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asignaciones' AND COLUMN_NAME = 'puntaje'"
    );
    
    if (!$checkColumn) {
        // La columna no existe, crearla
        $db->execute(
            "ALTER TABLE asignaciones ADD COLUMN puntaje INT DEFAULT 0 AFTER tipo_limpieza"
        );
    }
} catch (Exception $e) {
    // Ignorar error de esquema, posiblemente la columna ya existe or el error es menor
}

// Obtener input
$input = file_get_contents('php://input');
$data = json_decode($input, true);

$fecha = isset($data['fecha']) ? $data['fecha'] : date('Y-m-d');
$forzar = isset($data['forzar']) ? (bool)$data['forzar'] : false;
$numRutas = isset($data['num_rutas']) ? intval($data['num_rutas']) : 1;  // Default: 1 ruta (sistema de hojas de ruta)
$tipoLimpieza = isset($data['tipo_limpieza']) ? $data['tipo_limpieza'] : null;  // Nuevo: tipo elegido por usuario
$action = isset($data['action']) ? $data['action'] : 'auto_asignar';

// MANEJO DE ACCIONES
if ($action === 'eliminar_ruta') {
    // Eliminar una ruta específica (todas sus asignaciones)
    $rutaId = isset($data['ruta_id']) ? $data['ruta_id'] : null;
    if (!$rutaId) {
        echo json_encode(['success' => false, 'error' => 'ruta_id requerido']);
        exit;
    }
    
    try {
        $db->execute("DELETE FROM asignaciones WHERE ruta_id = ?", [$rutaId]);
        echo json_encode(['success' => true, 'message' => "Ruta $rutaId eliminada"]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if ($action === 'eliminar_todas_rutas') {
    // Eliminar todas las rutas de una fecha
    try {
        $db->execute("DELETE FROM asignaciones WHERE fecha = ? AND ruta_id IS NOT NULL", [$fecha]);
        echo json_encode(['success' => true, 'message' => "Todas las rutas de $fecha fueron eliminadas"]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

// MODO: Si viene num_rutas > 0, usar nuevo sistema de rutas (DEFECTO)
// Si num_rutas = 0 explícitamente, usar sistema clásico (directo a camarista)
if ($numRutas > 0) {
    try {
        autoAsignarConRutas($db, $config, $fecha, $numRutas, $forzar, $tipoLimpieza);
        exit;
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => 'Error en autoAsignarConRutas: ' . $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        exit;
    }
}

// No verificar asignaciones existentes - se permite crear nuevas rutas/asignaciones
// aunque ya existan otras en el mismo día (todo coexiste)
// No se eliminan asignaciones existentes - solo se agregan las nuevas

try {
    // PASO 1: CAMARISTAS
    $camaristas = $db->fetchAll(
        "SELECT c.id, c.nombre, c.apellido, c.turno, c.seccion, c.usuario_id,
                COALESCE(AVG(TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real)), 30) as velocidad_promedio
         FROM camaristas c
         LEFT JOIN asignaciones a ON c.id = a.camarista_id 
             AND a.estado = 'completada'
             AND a.hora_inicio_real IS NOT NULL 
             AND a.hora_fin_real IS NOT NULL
         WHERE c.activo = 1
         GROUP BY c.id, c.nombre, c.apellido, c.turno, c.seccion, c.usuario_id
         ORDER BY c.nombre"
    );
    
    if (empty($camaristas)) {
        throw new Exception('No hay camaristas activas');
    }
    
    foreach ($camaristas as &$c) {
        $c['asignadas'] = [];
        $c['minutos_asignados'] = 0;
        $c['velocidad_promedio'] = floatval($c['velocidad_promedio']);
        $c['pisos'] = !empty($c['seccion']) ? array_map('trim', explode(',', $c['seccion'])) : [];
    }
    unset($c);
    
    // PASO 2: HABITACIONES DE OPERA (llamada directa)
    $habitaciones = obtenerHabitacionesOpera($config);
    
    if (empty($habitaciones)) {
        throw new Exception('No hay habitaciones sucias para asignar');
    }
    
    // PASO 3: CLASIFICAR
    $checkouts = [];
    $stayovers = [];
    $dnd = [];
    
    foreach ($habitaciones as $hab) {
        // DND
        if (strtoupper($hab['dnd'] ?? '') === 'Y') {
            $dnd[] = $hab;
            continue;
        }
        
        // Checkout: habitación vacía o con reservationStatus de salida
        $foStatus = strtoupper($hab['foStatus'] ?? '');
        $resStatus = strtoupper($hab['reservationStatus'] ?? '');
        
        if (in_array($foStatus, ['VAC', 'VACANT']) || 
            in_array($resStatus, ['CHECKOUT', 'DEPARTURE', 'DEP', 'CO', 'DUE OUT'])) {
            $checkouts[] = $hab;
        } else {
            $stayovers[] = $hab;
        }
    }
    
    // PASO 4: ASIGNAR POR TURNO - USAR SISTEMA DE PUNTOS
    usort($checkouts, fn($a,$b) => intval($a['roomNumber']) - intval($b['roomNumber']));
    usort($stayovers, fn($a,$b) => intval($a['roomNumber']) - intval($b['roomNumber']));
    
    // Separar índices de camaristas por turno
    $camaristasPorTurno = [
        'AM' => [],
        'PM' => [],
        'NOCHE' => []
    ];
    
    foreach ($camaristas as $i => $c) {
        $turno = strtoupper(trim($c['turno'] ?? 'AM'));
        if (!isset($camaristasPorTurno[$turno])) {
            $turno = 'AM'; // Default
        }
        $camaristasPorTurno[$turno][] = $i;
    }
    
    // Definir horarios por turno - obtener desde configuración
    $horariosTurno = [
        'AM' => [
            'inicio' => $config->get('turno_am_inicio', '06:00'),
            'fin' => $config->get('turno_am_fin', '14:00')
        ],
        'PM' => [
            'inicio' => $config->get('turno_pm_inicio', '14:00'),
            'fin' => $config->get('turno_pm_fin', '22:00')
        ],
        'NOCHE' => [
            'inicio' => $config->get('turno_noche_inicio', '22:00'),
            'fin' => $config->get('turno_noche_fin', '06:00')
        ]
    ];
    
    // Combinar todas las habitaciones con PUNTAJES
    $todasHabitaciones = [];
    $hotelId = 1;
    
    foreach ($checkouts as $h) {
        $h['tipo_limpieza'] = 'salida';
        
        // Obtener puntaje del código
        $puntajeCodigo = $db->fetchColumn(
            "SELECT puntaje FROM puntajes_codigo_habitacion 
             WHERE hotel_id = ? AND codigo_habitacion = ? AND activo = 1",
            [$hotelId, $h['roomNumber']]
        );
        $puntajeCodigo = $puntajeCodigo ? intval($puntajeCodigo) : 0;
        
        // Obtener puntaje del tipo
        $puntajeTipo = $db->fetchColumn(
            "SELECT puntaje FROM puntajes_tipo_limpieza 
             WHERE hotel_id = ? AND tipo_limpieza = ? AND activo = 1",
            [$hotelId, 'salida']
        );
        $puntajeTipo = $puntajeTipo ? intval($puntajeTipo) : 5;
        
        $h['puntaje'] = max(5, $puntajeCodigo + $puntajeTipo);
        $h['tiempo'] = max(5, intval($h['puntaje'] * 3)); // 3 minutos por punto aproximadamente
        $todasHabitaciones[] = $h;
    }
    
    foreach ($stayovers as $h) {
        $h['tipo_limpieza'] = 'normal';
        
        // Obtener puntaje del código
        $puntajeCodigo = $db->fetchColumn(
            "SELECT puntaje FROM puntajes_codigo_habitacion 
             WHERE hotel_id = ? AND codigo_habitacion = ? AND activo = 1",
            [$hotelId, $h['roomNumber']]
        );
        $puntajeCodigo = $puntajeCodigo ? intval($puntajeCodigo) : 0;
        
        // Obtener puntaje del tipo
        $puntajeTipo = $db->fetchColumn(
            "SELECT puntaje FROM puntajes_tipo_limpieza 
             WHERE hotel_id = ? AND tipo_limpieza = ? AND activo = 1",
            [$hotelId, 'normal']
        );
        $puntajeTipo = $puntajeTipo ? intval($puntajeTipo) : 3;
        
        $h['puntaje'] = max(3, $puntajeCodigo + $puntajeTipo);
        $h['tiempo'] = max(3, intval($h['puntaje'] * 3)); // 3 minutos por punto
        $todasHabitaciones[] = $h;
    }
    
    foreach ($dnd as $h) {
        $h['tipo_limpieza'] = 'normal';
        $h['puntaje'] = 0;
        $h['tiempo'] = 0;
        $todasHabitaciones[] = $h;
    }
    
    // Extraer piso de cada habitación
    foreach ($todasHabitaciones as &$hab) {
        $hab['piso'] = extraerPiso($hab['roomNumber']);
    }
    unset($hab);
    
    // Ordenar por piso y número de habitación
    usort($todasHabitaciones, function($a, $b) {
        $pisoA = intval($a['piso']);
        $pisoB = intval($b['piso']);
        if ($pisoA !== $pisoB) return $pisoA - $pisoB;
        return intval($a['roomNumber']) - intval($b['roomNumber']);
    });
    
    // Función para encontrar la mejor camarista disponible
    $encontrarMejorCamarista = function($turnosPermitidos, $tiempoRequerido, $pisoPreferido = null) use (&$camaristas, $camaristasPorTurno, $horariosTurno) {
        $mejorIdx = null;
        $menorCarga = PHP_INT_MAX;
        $mejorCoincidePiso = false;
        
        foreach ($turnosPermitidos as $turno) {
            if (!isset($camaristasPorTurno[$turno])) continue;
            
            $horario = $horariosTurno[$turno];
            $horaMaxMinutos = strtotime($horario['fin']) > strtotime($horario['inicio']) 
                ? (strtotime($horario['fin']) - strtotime($horario['inicio'])) / 60
                : ((strtotime($horario['fin']) + 86400) - strtotime($horario['inicio'])) / 60; // Para turno noche que cruza medianoche
            
            foreach ($camaristasPorTurno[$turno] as $idx) {
                $c = $camaristas[$idx];
                $minutosUsados = $c['minutos_asignados'];
                
                // Verificar si tiene capacidad
                if ($minutosUsados + $tiempoRequerido > $horaMaxMinutos) {
                    continue;
                }
                
                // Verificar si coincide con piso preferido
                $coincidePiso = false;
                if ($pisoPreferido !== null && !empty($c['pisos'])) {
                    $coincidePiso = in_array($pisoPreferido, $c['pisos']);
                }
                
                // Priorizar: 1) coincidencia de piso, 2) menor carga
                if ($coincidePiso && !$mejorCoincidePiso) {
                    $mejorIdx = $idx;
                    $menorCarga = $minutosUsados;
                    $mejorCoincidePiso = true;
                } elseif ($coincidePiso == $mejorCoincidePiso && $minutosUsados < $menorCarga) {
                    $mejorIdx = $idx;
                    $menorCarga = $minutosUsados;
                }
            }
        }
        
        return $mejorIdx;
    };
    
    // Asignar cada habitación - SEPARAR STAYOVERS Y CHECKOUTS
    $duracionAsignacion = 30; // 30 minutos por habitación
    
    // Obtener horas de inicio según tipo
    $horaInicioStayover = $config->get('turno_am_inicio', '06:00');
    $horaInicioCheckout = $config->get('hora_inicio_limpieza_checkout', '14:00');
    
    // PASO 4A: ASIGNAR STAYOVERS primero (desde turno_am_inicio)
    $horaActualGlobal = strtotime($horaInicioStayover);
    
    foreach ($todasHabitaciones as $hab) {
        // Solo procesar STAYOVERS en esta pasada
        if ($hab['tipo_limpieza'] === 'salida') {
            continue;
        }
        
        $tiempoRequerido = $hab['tiempo'];
        $piso = $hab['piso'];
        $tipo = $hab['tipo_limpieza'];
        
        // Para stayovers, intentar AM primero, luego PM y NOCHE
        $turnosOrden = ['AM', 'PM', 'NOCHE'];
        
        $idxCamarista = $encontrarMejorCamarista($turnosOrden, $tiempoRequerido, $piso);
        
        if ($idxCamarista === null) {
            continue; // No hay camarista disponible
        }
        
        // Asignación SECUENCIAL: horario global progresivo
        $horaInicio = date('H:i', $horaActualGlobal);
        $horaFin = date('H:i', $horaActualGlobal + ($duracionAsignacion * 60));
        
        $camaristas[$idxCamarista]['asignadas'][] = [
            'habitacion' => $hab['roomNumber'],
            'tipo' => $tipo,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'piso' => $piso,
            'puntaje' => $hab['puntaje'] ?? 0
        ];
        
        $camaristas[$idxCamarista]['minutos_asignados'] += $tiempoRequerido;
        
        // Incrementar tiempo global para la siguiente habitación
        $horaActualGlobal += ($duracionAsignacion * 60);
    }
    
    // PASO 4B: ASIGNAR CHECKOUTS después (desde hora_inicio_limpieza_checkout)
    $horaActualGlobal = strtotime($horaInicioCheckout);
    
    foreach ($todasHabitaciones as $hab) {
        // Solo procesar CHECKOUTS en esta pasada
        if ($hab['tipo_limpieza'] !== 'salida') {
            continue;
        }
        
        $tiempoRequerido = $hab['tiempo'];
        $piso = $hab['piso'];
        $tipo = $hab['tipo_limpieza'];
        
        // Para checkouts, intentar PM primero (después turno_pm_inicio), luego NOCHE, luego AM si es necesario
        // Pero mantener disponibilidad en AM si hay capacidad
        $turnosOrden = ['PM', 'NOCHE', 'AM'];
        
        $idxCamarista = $encontrarMejorCamarista($turnosOrden, $tiempoRequerido, $piso);
        
        if ($idxCamarista === null) {
            continue; // No hay camarista disponible
        }
        
        // Asignación SECUENCIAL: horario global progresivo
        $horaInicio = date('H:i', $horaActualGlobal);
        $horaFin = date('H:i', $horaActualGlobal + ($duracionAsignacion * 60));
        
        $camaristas[$idxCamarista]['asignadas'][] = [
            'habitacion' => $hab['roomNumber'],
            'tipo' => $tipo,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'piso' => $piso,
            'puntaje' => $hab['puntaje'] ?? 0
        ];
        
        $camaristas[$idxCamarista]['minutos_asignados'] += $tiempoRequerido;
        
        // Incrementar tiempo global para la siguiente habitación
        $horaActualGlobal += ($duracionAsignacion * 60);
    }
    
    // PASO 5: GUARDAR
    $asignacionesCreadas = 0;
    
    foreach ($camaristas as $c) {
        foreach ($c['asignadas'] as $asig) {
            $db->execute(
                "INSERT INTO asignaciones 
                 (fecha, habitacion, camarista_id, hora_inicio, hora_fin, tipo_limpieza, puntaje, estado)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'pendiente')",
                [$fecha, $asig['habitacion'], $c['id'], $asig['hora_inicio'], $asig['hora_fin'], $asig['tipo'], $asig['puntaje']]
            );
            $asignacionesCreadas++;
        }
    }
    
    // PASO 5.5: ENVIAR NOTIFICACIONES VÍA POLLING
    foreach ($camaristas as $c) {
        if (count($c['asignadas']) > 0) {
            $habitacionesAsignadas = array_column($c['asignadas'], 'habitacion');
            $cantidadHabitaciones = count($habitacionesAsignadas);
            
            $notificationPayload = json_encode([
                'type' => 'auto_assignment',
                'camarista_id' => (int)$c['id'],
                'title' => '🔔 Nuevas Asignaciones',
                'body' => $cantidadHabitaciones . ' habitación(es) asignada(s) para hoy',
                'data' => [
                    'type' => 'auto_assignment',
                    'cantidad_habitaciones' => $cantidadHabitaciones,
                    'habitaciones' => $habitacionesAsignadas,
                    'fecha' => $fecha,
                    'url' => '/mis_tareas.php'
                ]
            ]);
            
            // Codificar la notificación como JSON y guardar en queue
            $notifDir = dirname(__DIR__) . '/temp/notifications';
            if (!is_dir($notifDir)) {
                mkdir($notifDir, 0755, true);
            }
            
            $notifFile = $notifDir . '/camarista_' . (int)$c['id'] . '.json';
            $existingNotifications = [];
            if (file_exists($notifFile)) {
                $existingContent = json_decode(file_get_contents($notifFile), true);
                if (is_array($existingContent)) {
                    $existingNotifications = $existingContent;
                }
            }
            
            $existingNotifications[] = json_decode($notificationPayload, true);
            file_put_contents($notifFile, json_encode($existingNotifications, JSON_UNESCAPED_UNICODE));
            
            error_log('[AUTO_ASIGNAR] Notificación enqueued para camarista ' . $c['id'] . ' - ' . $c['nombre']);
        }
    }
    
    // PASO 6: RESPUESTA
    // Las notificaciones polling ya se enviaron en PASO 5.5
    
    $distribucion = [];
    foreach ($camaristas as $c) {
        if (count($c['asignadas']) > 0) {
            $distribucion[] = [
                'camarista_id' => $c['id'],
                'usuario_id' => $c['usuario_id'] ?? null,
                'camarista' => trim($c['nombre'] . ' ' . ($c['apellido'] ?? '')),
                'turno' => $c['turno'],
                'cantidad' => count($c['asignadas']),
                'habitaciones' => array_column($c['asignadas'], 'habitacion')
            ];
        }
    }
    
    echo json_encode([
        'success' => true,
        'message' => "Auto-asignación completada: {$asignacionesCreadas} asignaciones creadas",
        'fecha' => $fecha,
        'estadisticas' => [
            'total_asignadas' => $asignacionesCreadas,
            'checkouts' => count($checkouts),
            'stayovers' => count($stayovers),
            'dnd' => count($dnd),
            'camaristas_activas' => count($camaristas),
            'camaristas_AM' => count($camaristasPorTurno['AM']),
            'camaristas_PM' => count($camaristasPorTurno['PM']),
            'camaristas_NOCHE' => count($camaristasPorTurno['NOCHE']),
            'habitaciones_disponibles' => count($checkouts) + count($stayovers) + count($dnd)
        ],
        'distribucion' => $distribucion
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

// ============================================
// AUTO-ASIGNACIÓN CON HOJAS DE RUTA (NUEVO)
// ============================================

function autoAsignarConRutas($db, $config, $fecha, $numRutas, $forzar, $tipoLimpieza = null) {
    try {
        // Validar numRutas
        if ($numRutas < 1) {
            throw new Exception('Debe especificar al menos 1 hoja de ruta');
        }
        
        // No verificar ni borrar asignaciones existentes - permitir que TODO coexista en el mismo día
        
        // PASO 1: OBTENER HABITACIONES DE OPERA
        $habitaciones = obtenerHabitacionesOpera($config);
        
        if (empty($habitaciones)) {
            throw new Exception('No hay habitaciones sucias para asignar');
        }
        
        // PASO 2: CLASIFICAR
        $checkouts = [];
        $stayovers = [];
        $dnd = [];
        
        foreach ($habitaciones as $hab) {
            // DND
            if (strtoupper($hab['dnd'] ?? '') === 'Y') {
                $dnd[] = $hab;
                continue;
            }
            
            // Checkout
            $foStatus = strtoupper($hab['foStatus'] ?? '');
            $resStatus = strtoupper($hab['reservationStatus'] ?? '');
            
            if (in_array($foStatus, ['VAC', 'VACANT']) || 
                in_array($resStatus, ['CHECKOUT', 'DEPARTURE', 'DEP', 'CO', 'DUE OUT'])) {
                $checkouts[] = $hab;
            } else {
                $stayovers[] = $hab;
            }
        }
        
        // PASO 3: PREPARAR TODAS LAS HABITACIONES CON TIPO Y PUNTAJE
        // Usa las nuevas tablas: puntajes_codigo_habitacion + puntajes_tipo_limpieza
        // Si el usuario especificó tipo_limpieza, usarlo para todas las habitaciones
        // Si no, usar lógica por defecto (salida para checkouts, normal para stayovers)
        $todasHabitaciones = [];
        $hotelId = 1;
        
        // Definir tipo por defecto para cada categoría
        $tipoCheckout = ($tipoLimpieza && in_array($tipoLimpieza, ['normal', 'express', 'profunda', 'salida'])) ? $tipoLimpieza : 'salida';
        $tipoStayover = ($tipoLimpieza && in_array($tipoLimpieza, ['normal', 'express', 'profunda', 'salida'])) ? $tipoLimpieza : 'normal';
        
        foreach ($checkouts as $h) {
            $h['tipo_limpieza'] = $tipoCheckout;
            $h['piso'] = extraerPiso($h['roomNumber']);
            
            // Obtener puntaje del código de habitación
            $puntajeCodigo = $db->fetchColumn(
                "SELECT puntaje FROM puntajes_codigo_habitacion 
                 WHERE hotel_id = ? AND codigo_habitacion = ? AND activo = 1",
                [$hotelId, $h['roomNumber']]
            );
            $puntajeCodigo = $puntajeCodigo ? intval($puntajeCodigo) : 0;
            
            // Obtener puntaje del tipo de limpieza seleccionado
            $puntajeTipo = $db->fetchColumn(
                "SELECT puntaje FROM puntajes_tipo_limpieza 
                 WHERE hotel_id = ? AND tipo_limpieza = ? AND activo = 1",
                [$hotelId, $tipoCheckout]
            );
            $puntajeTipo = $puntajeTipo ? intval($puntajeTipo) : 5;  // Default 5
            
            // Fórmula: Suma de ambos puntos
            $h['puntaje'] = max(5, $puntajeCodigo + $puntajeTipo);  // Mínimo 5 puntos
            $h['puntaje_codigo'] = $puntajeCodigo;
            $h['puntaje_tipo'] = $puntajeTipo;
            $todasHabitaciones[] = $h;
        }
        foreach ($stayovers as $h) {
            $h['tipo_limpieza'] = $tipoStayover;
            $h['piso'] = extraerPiso($h['roomNumber']);
            
            // Obtener puntaje del código de habitación
            $puntajeCodigo = $db->fetchColumn(
                "SELECT puntaje FROM puntajes_codigo_habitacion 
                 WHERE hotel_id = ? AND codigo_habitacion = ? AND activo = 1",
                [$hotelId, $h['roomNumber']]
            );
            $puntajeCodigo = $puntajeCodigo ? intval($puntajeCodigo) : 0;
            
            // Obtener puntaje del tipo de limpieza seleccionado
            $puntajeTipo = $db->fetchColumn(
                "SELECT puntaje FROM puntajes_tipo_limpieza 
                 WHERE hotel_id = ? AND tipo_limpieza = ? AND activo = 1",
                [$hotelId, $tipoStayover]
            );
            $puntajeTipo = $puntajeTipo ? intval($puntajeTipo) : 3;  // Default 3
            
            // Fórmula: Suma de ambos puntos
            $h['puntaje'] = max(3, $puntajeCodigo + $puntajeTipo);  // Mínimo 3 puntos
            $h['puntaje_codigo'] = $puntajeCodigo;
            $h['puntaje_tipo'] = $puntajeTipo;
            $todasHabitaciones[] = $h;
        }
        foreach ($dnd as $h) {
            $h['tipo_limpieza'] = 'normal';  // DND siempre 'normal' (no se asigna anyway)
            $h['piso'] = extraerPiso($h['roomNumber']);
            // DND no se asigna, puntaje = 0
            $h['puntaje'] = 0;
            $h['puntaje_codigo'] = 0;
            $h['puntaje_tipo'] = 0;
            $todasHabitaciones[] = $h;
        }
        
        // Ordenar por piso y número de habitación
        usort($todasHabitaciones, function($a, $b) {
            $pisoA = intval($a['piso']);
            $pisoB = intval($b['piso']);
            if ($pisoA !== $pisoB) return $pisoA - $pisoB;
            return intval($a['roomNumber']) - intval($b['roomNumber']);
        });
        
        // Agrupar habitaciones por piso
        $habitacionesPorPiso = [];
        foreach ($todasHabitaciones as $hab) {
            $piso = $hab['piso'];
            if (!isset($habitacionesPorPiso[$piso])) {
                $habitacionesPorPiso[$piso] = [];
            }
            $habitacionesPorPiso[$piso][] = $hab;
        }
        
        // Ordenar pisos por número
        ksort($habitacionesPorPiso);
        
        // PASO 5: DISTRIBUIR EN RUTAS CON BALANCE DE CARGA (basado en PUNTAJES)
        // Mantener agrupación por piso - distribuyendo cada piso en round-robin
        $rutas = [];
        for ($i = 0; $i < $numRutas; $i++) {
            $rutas[$i] = [
                'ruta_id' => generarRutaId($fecha, $i + 1, $tipoLimpieza),  // Incluir tipoLimpieza en ID
                'habitaciones' => [],
                'totalPuntaje' => 0  // Cambio: totalPuntaje en lugar de totalMinutos
            ];
        }
        
        // Algoritmo SECUENCIAL POR PISO CON BALANCE DE CARGA
        // Llena las rutas secuencialmente manteniendo pisos agrupados y balanceando carga
        
        // Calcular puntaje total y carga objetivo por ruta
        $puntajeTotal = 0;
        foreach ($todasHabitaciones as $hab) {
            $puntajeTotal += $hab['puntaje'];
        }
        $cargaObjetivo = $puntajeTotal / $numRutas;
        
        foreach ($habitacionesPorPiso as $piso => $habitacionesDelPiso) {
            foreach ($habitacionesDelPiso as $hab) {
                // Buscar la primera ruta que está BAJO la carga objetivo
                $rutaSeleccionada = -1;
                for ($i = 0; $i < $numRutas; $i++) {
                    if ($rutas[$i]['totalPuntaje'] < $cargaObjetivo) {
                        $rutaSeleccionada = $i;
                        break;  // Usar la primera que está bajo objetivo
                    }
                }
                
                // Si todas están sobre objetivo, usar la ruta con menor carga
                if ($rutaSeleccionada === -1) {
                    $menorCargaPuntaje = PHP_INT_MAX;
                    for ($i = 0; $i < $numRutas; $i++) {
                        if ($rutas[$i]['totalPuntaje'] < $menorCargaPuntaje) {
                            $menorCargaPuntaje = $rutas[$i]['totalPuntaje'];
                            $rutaSeleccionada = $i;
                        }
                    }
                }
                
                // Agregar a la ruta seleccionada
                $rutas[$rutaSeleccionada]['habitaciones'][] = $hab;
                $rutas[$rutaSeleccionada]['totalPuntaje'] += $hab['puntaje'];
            }
        }
        
        // PASO 6: CALCULAR HORARIOS Y CREAR ASIGNACIONES
        // TODAS LAS RUTAS COMIENZAN A LA MISMA HORA (turno_am_inicio)
        // Cada habitación dentro de una ruta = 25 minutos de duración
        // Secuencial DENTRO de cada ruta
        $asignacionesCreadas = 0;
        $detalleRutas = [];
        
        // Obtener horario de inicio desde la configuración
        $horaBaseGlobal = $config->get('turno_am_inicio', '06:00');
        
        // Duración por tipo de limpieza
        $duracionesPorTipo = [
            'express' => 15,
            'normal' => 25,
            'salida' => 30,
            'profunda' => 45
        ];
        
        // Primero, crear details de rutas y asignar a BD
        foreach ($rutas as $ruteIndex => $ruta) {
            // Cada ruta COMIENZA en el mismo horario de inicio
            $horaActualRuta = strtotime($horaBaseGlobal);
            
            // La ruta tendrá habitaciones con diferentes horarios
            // La duración depende del tipo de limpieza de cada habitación
            $detalleHabitaciones = [];
            $horaInicioRutaPrimera = null;
            $horaFinRutaUltima = null;
            
            // Todas las habitaciones de la ruta, secuenciales
            foreach ($ruta['habitaciones'] as $hab) {
                // Obtener duración según tipo de limpieza
                $tipoHab = $hab['tipo_limpieza'];
                $duracionMinutos = isset($duracionesPorTipo[$tipoHab]) 
                    ? $duracionesPorTipo[$tipoHab] 
                    : 25;  // Default 25 si no existe
                
                $horaInicio = date('H:i', $horaActualRuta);
                $horaFin = date('H:i', $horaActualRuta + ($duracionMinutos * 60));
                
                // Guardar primera y última para el resumen de la ruta
                if ($horaInicioRutaPrimera === null) {
                    $horaInicioRutaPrimera = $horaInicio;
                }
                $horaFinRutaUltima = $horaFin;
                
                // Insertar en BD
                $db->execute(
                    "INSERT INTO asignaciones 
                     (fecha, habitacion, camarista_id, ruta_id, hora_inicio, hora_fin, tipo_limpieza, puntaje, estado)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')",
                    [
                        $fecha,
                        $hab['roomNumber'],
                        null,  // Sin camarista inicialmente
                        $ruta['ruta_id'],
                        $horaInicio,
                        $horaFin,
                        $hab['tipo_limpieza'],
                        $hab['puntaje']
                    ]
                );
                
                $asignacionesCreadas++;
                $detalleHabitaciones[] = [
                    'habitacion' => $hab['roomNumber'],
                    'tipo' => $hab['tipo_limpieza'],
                    'puntaje' => $hab['puntaje'],
                    'hora_inicio' => $horaInicio,
                    'hora_fin' => $horaFin
                ];
                
                // Incrementar tiempo DENTRO de la ruta solamente
                $horaActualRuta += ($duracionMinutos * 60);
            }
            
            // Obtener tipos únicos usados en esta ruta
            $tiposUnicos = array_unique(array_column($ruta['habitaciones'], 'tipo_limpieza'));
            
            $detalleRutas[] = [
                'ruta_id' => $ruta['ruta_id'],
                'cantidad_habitaciones' => count($ruta['habitaciones']),
                'total_puntaje' => $ruta['totalPuntaje'],
                'hora_inicio' => $horaInicioRutaPrimera,
                'hora_fin' => $horaFinRutaUltima,
                'tipo_limpieza_seleccionado' => $tipoLimpieza,  // Tipo elegido por usuario (puede ser null)
                'tipos_limpieza' => $tiposUnicos,  // Tipos reales usados
                'habitaciones' => array_column($detalleHabitaciones, 'habitacion')  // Solo números de habitación
            ];
        }
        
        // PASO 7: RESPUESTA
        echo json_encode([
            'success' => true,
            'message' => "Auto-asignación con rutas completada: {$asignacionesCreadas} asignaciones en {$numRutas} hojas de ruta",
            'fecha' => $fecha,
            'estadisticas' => [
                'total_asignadas' => $asignacionesCreadas,
                'total_rutas' => count($rutas),
                'checkouts' => count($checkouts),
                'stayovers' => count($stayovers),
                'dnd' => count($dnd),
                'habitaciones_disponibles' => count($todasHabitaciones)
            ],
            'rutas' => $detalleRutas
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * Genera un ID único para una hoja de ruta
 * Formato: RUT-YYYY-MM-DD-[TIPO]-NNN
 * Si tipoLimpieza es null, usa "AUTO" para rutas con lógica automática
 */
function generarRutaId($fecha, $numero, $tipoLimpieza = null) {
    if ($tipoLimpieza) {
        return sprintf('RUT-%s-%s-%03d', $fecha, strtoupper($tipoLimpieza), $numero);
    }
    return sprintf('RUT-%s-AUTO-%03d', $fecha, $numero);
}

// ============================================
// FUNCIONES OPERA 
// ============================================

function guidv4() {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x', str_split(bin2hex($data), 2));
}

function obtenerHabitacionesOpera($config) {
    $operaConfig = $config->getOperaConfig();
    
    if (!$operaConfig) {
        throw new Exception('Configuración OPERA no encontrada');
    }
    
    // Construir request SOAP
    $chain = htmlspecialchars($operaConfig['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($operaConfig['hotel_code'], ENT_XML1);
    
    $bodyXml = '<FetchHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">'
             . "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />"
             . '<Criteria/>'
             . '</FetchHouseKeepingRoomStatusRequest>';
    
    // Enviar request
    $response = sendOperaRequest($operaConfig, $bodyXml);
    
    if (!$response['success']) {
        throw new Exception('Error al consultar OPERA: ' . ($response['error'] ?? 'HTTP ' . $response['http_code']));
    }
    
    // Parsear respuesta
    $rooms = parseOperaResponse($response['raw']);
    
    // Filtrar solo habitaciones sucias (DIRTY o DI)
    $habitacionesSucias = array_filter($rooms, function($room) {
        $roomStatus = strtoupper($room['roomStatus'] ?? '');
        return $roomStatus === 'DIRTY' || $roomStatus === 'DI';
    });
    
    return array_values($habitacionesSucias);
}

function sendOperaRequest($cfg, $bodyXml) {
    $endpoint = $cfg['endpoint'];
    
    // Para header wsa:To: convertir HTTPS → HTTP
    $endpointForWsaTo = $endpoint;
    if (strpos($endpointForWsaTo, 'https://') === 0) {
        $endpointForWsaTo = 'http://' . substr($endpointForWsaTo, 8);
    }
    
    // Para CURL: mantener endpoint tal cual (HTTPS)
    
    $soapAction = rtrim($cfg['soap_action_base'], '#') . '#FetchHouseKeepingRoomStatus';
    $messageId = "urn:uuid:" . guidv4();
    $transactionID = guidv4();
    $timestamp = gmdate("Y-m-d\TH:i:s\Z");
    
    $ogHeader = '<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" '
              . 'transactionID="' . $transactionID . '" '
              . 'timeStamp="' . $timestamp . '" '
              . 'primaryLangID="EN" '
              . 'channelValidation="false" '
              . 'terminalID="' . $cfg['terminal_id'] . '">'
              . '<Origin systemType="' . $cfg['system_type'] . '" />'
              . '<Destination systemType="' . $cfg['destination_system'] . '" />'
              . '<Authentication>'
              . '<UserCredentials>'
              . '<UserName>' . $cfg['username'] . '</UserName>'
              . '<UserPassword>' . $cfg['password'] . '</UserPassword>'
              . '<Domain>' . $cfg['domain'] . '</Domain>'
              . '<SecurityId>' . $cfg['chain_code'] . '</SecurityId>'
              . '</UserCredentials>'
              . '<Licence><Key/></Licence>'
              . '</Authentication>'
              . '</OGHeader>';
    
    $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">'
        . '<soap:Header>'
        . '<wsa:Action>' . htmlspecialchars($soapAction, ENT_XML1) . '</wsa:Action>'
        . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
        . '<wsa:To>' . htmlspecialchars($endpointForWsaTo, ENT_XML1) . '</wsa:To>'
        . $ogHeader
        . '</soap:Header>'
        . '<soap:Body>'
        . $bodyXml
        . '</soap:Body>'
        . '</soap:Envelope>';
    
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: text/xml; charset=utf-8",
        "SOAPAction: \"{$soapAction}\"",
        "Accept: text/xml"
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    return [
        'success' => ($response !== false && $httpCode === 200),
        'http_code' => $httpCode,
        'raw' => $response,
        'error' => $error
    ];
}

function parseOperaResponse($xmlString) {
    $rooms = [];
    
    // Limpiar XML
    $xmlString = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xmlString);
    if (substr($xmlString, 0, 3) === "\xEF\xBB\xBF") {
        $xmlString = substr($xmlString, 3);
    }
    $xmlString = trim($xmlString);
    
    libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    
    if (!$dom->loadXML($xmlString)) {
        return $rooms;
    }
    
    $xpath = new DOMXPath($dom);
    
    // Buscar nodos de habitación
    $nodes = $xpath->query("//*[local-name()='HKRoomStatus' or local-name()='HouseKeepingRoomStatus' or local-name()='HKRoom']");
    
    foreach ($nodes as $node) {
        if (!($node instanceof DOMElement)) continue;
        
        $getValue = function($names) use ($xpath, $node) {
            foreach ((array)$names as $n) {
                if ($node->hasAttribute($n)) {
                    $v = trim($node->getAttribute($n));
                    if ($v !== '') return $v;
                }
                $val = $xpath->evaluate("string(.//*[local-name()='{$n}'][1])", $node);
                if ($val !== null && trim($val) !== '') return trim($val);
            }
            return '';
        };
        
        $roomNumber = $getValue(['RoomNumber', 'Room', 'Number', 'Code']);
        if ($roomNumber === '') continue;
        
        $rooms[] = [
            'roomNumber' => $roomNumber,
            'roomStatus' => strtoupper($getValue(['RoomStatus', 'roomStatus', 'RoomStatusCode'])),
            'foStatus' => strtoupper($getValue(['FrontOfficeStatus', 'FOStatus', 'FrontOffice', 'FO'])),
            'roomType' => $getValue(['RoomType', 'Type', 'RoomTypeCode']),
            'floor' => ltrim($getValue(['Floor', 'RoomFloor', 'FloorNumber']), "0"),
            'reservationStatus' => $getValue(['ReservationStatus', 'ResStatus', 'Reservation']),
            'dnd' => $getValue(['DND', 'DoNotDisturb', 'DoNotDisturbFlag']),
        ];
    }
    
    return $rooms;
}

// ============================================
// FUNCIÓN ASIGNACIÓN OPTIMIZADA
// ============================================

/**
 * Asigna habitaciones a camaristas de forma optimizada:
 * 1. Si la camarista tiene pisos asignados, prioriza esas habitaciones
 * 2. Agrupa habitaciones contiguas/mismo piso para minimizar recorrido
 * 3. Balancea carga entre camaristas
 */
function asignarHabitacionesOptimizado(&$habitaciones, &$camaristas, $tiempoBase, $tipo, $horaMin, $horaMax) {
    if (empty($habitaciones) || empty($camaristas)) {
        return;
    }
    
    // Paso 1: Extraer piso de cada habitación y agrupar por piso
    $habitacionesPorPiso = [];
    foreach ($habitaciones as &$hab) {
        $piso = extraerPiso($hab['roomNumber']);
        $hab['piso'] = $piso;
        if (!isset($habitacionesPorPiso[$piso])) {
            $habitacionesPorPiso[$piso] = [];
        }
        $habitacionesPorPiso[$piso][] = $hab;
    }
    unset($hab);
    
    // Ordenar habitaciones dentro de cada piso por número
    foreach ($habitacionesPorPiso as $piso => &$habs) {
        usort($habs, fn($a, $b) => intval($a['roomNumber']) - intval($b['roomNumber']));
    }
    unset($habs);
    
    // Ordenar pisos numéricamente
    ksort($habitacionesPorPiso, SORT_NUMERIC);
    
    // Paso 2: Asignar habitaciones a camaristas con pisos asignados primero
    $habitacionesAsignadas = [];
    
    foreach ($camaristas as $i => &$camarista) {
        if (!empty($camarista['pisos'])) {
            foreach ($camarista['pisos'] as $pisoAsignado) {
                $pisoAsignado = trim($pisoAsignado);
                if (isset($habitacionesPorPiso[$pisoAsignado])) {
                    foreach ($habitacionesPorPiso[$pisoAsignado] as $hab) {
                        if (in_array($hab['roomNumber'], $habitacionesAsignadas)) {
                            continue;
                        }
                        
                        // Verificar si puede asignar más (no exceder hora máxima)
                        $minutosDesdeInicio = $camarista['minutos_asignados'];
                        $horaInicioBase = strtotime($horaMin);
                        $horaFin = date('H:i', $horaInicioBase + (($minutosDesdeInicio + $tiempoBase) * 60));
                        
                        if (strtotime($horaFin) > strtotime($horaMax)) {
                            break; // Esta camarista ya no puede recibir más
                        }
                        
                        $horaInicio = date('H:i', $horaInicioBase + ($minutosDesdeInicio * 60));
                        
                        $camarista['asignadas'][] = [
                            'habitacion' => $hab['roomNumber'],
                            'tipo' => $tipo,
                            'hora_inicio' => $horaInicio,
                            'hora_fin' => $horaFin,
                            'piso' => $hab['piso']
                        ];
                        
                        $camarista['minutos_asignados'] += $tiempoBase;
                        $habitacionesAsignadas[] = $hab['roomNumber'];
                    }
                }
            }
        }
    }
    unset($camarista);
    
    // Paso 3: Asignar habitaciones restantes por proximidad
    // Recolectar habitaciones no asignadas, ordenadas por piso y número
    $habitacionesRestantes = [];
    foreach ($habitacionesPorPiso as $piso => $habs) {
        foreach ($habs as $hab) {
            if (!in_array($hab['roomNumber'], $habitacionesAsignadas)) {
                $habitacionesRestantes[] = $hab;
            }
        }
    }
    
    // Asignar restantes usando lógica de bloques contiguos
    while (!empty($habitacionesRestantes)) {
        // Encontrar camarista con menos carga que aún puede recibir habitaciones
        $mejorCamarista = null;
        $menorCarga = PHP_INT_MAX;
        
        foreach ($camaristas as $i => $c) {
            // Verificar si puede recibir más habitaciones
            $minutosDesdeInicio = $c['minutos_asignados'];
            $horaInicioBase = strtotime($horaMin);
            $horaFin = date('H:i', $horaInicioBase + (($minutosDesdeInicio + $tiempoBase) * 60));
            
            if (strtotime($horaFin) <= strtotime($horaMax) && $c['minutos_asignados'] < $menorCarga) {
                $menorCarga = $c['minutos_asignados'];
                $mejorCamarista = $i;
            }
        }
        
        if ($mejorCamarista === null) {
            break; // Ninguna camarista puede recibir más habitaciones
        }
        
        // Determinar el piso preferido para esta camarista (donde ya tiene habitaciones o el primero disponible)
        $pisoPreferido = null;
        if (!empty($camaristas[$mejorCamarista]['asignadas'])) {
            // Usar el último piso donde se asignó para mantener continuidad
            $ultimaAsignada = end($camaristas[$mejorCamarista]['asignadas']);
            $pisoPreferido = $ultimaAsignada['piso'] ?? null;
        }
        
        // Buscar habitación en el piso preferido, o la primera disponible
        $habitacionSeleccionada = null;
        $indiceSeleccionado = null;
        
        if ($pisoPreferido !== null) {
            // Buscar en el piso preferido
            foreach ($habitacionesRestantes as $idx => $hab) {
                if ($hab['piso'] == $pisoPreferido) {
                    $habitacionSeleccionada = $hab;
                    $indiceSeleccionado = $idx;
                    break;
                }
            }
        }
        
        // Si no hay en el piso preferido, tomar la primera disponible
        if ($habitacionSeleccionada === null) {
            $habitacionSeleccionada = $habitacionesRestantes[0];
            $indiceSeleccionado = 0;
        }
        
        // Asignar la habitación
        $minutosDesdeInicio = $camaristas[$mejorCamarista]['minutos_asignados'];
        $horaInicioBase = strtotime($horaMin);
        $horaInicio = date('H:i', $horaInicioBase + ($minutosDesdeInicio * 60));
        $horaFin = date('H:i', $horaInicioBase + (($minutosDesdeInicio + $tiempoBase) * 60));
        
        $camaristas[$mejorCamarista]['asignadas'][] = [
            'habitacion' => $habitacionSeleccionada['roomNumber'],
            'tipo' => $tipo,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'piso' => $habitacionSeleccionada['piso']
        ];
        
        $camaristas[$mejorCamarista]['minutos_asignados'] += $tiempoBase;
        
        // Remover de la lista de restantes
        array_splice($habitacionesRestantes, $indiceSeleccionado, 1);
    }
}

/**
 * Extrae el número de piso de un número de habitación
 * Ejemplos: 101 -> 1, 1502 -> 15, 205 -> 2, 3001 -> 30
 */
function extraerPiso($roomNumber) {
    $num = preg_replace('/[^0-9]/', '', $roomNumber);
    $len = strlen($num);
    
    if ($len <= 2) {
        return '1'; // Habitaciones 01-99 se asumen piso 1
    } elseif ($len == 3) {
        return substr($num, 0, 1); // 101 -> piso 1, 205 -> piso 2
    } elseif ($len == 4) {
        // Puede ser piso 1-9 con hab 001-999, o piso 10-99 con hab 01-99
        $primerDigito = intval(substr($num, 0, 1));
        $segundoDigito = intval(substr($num, 1, 1));
        
        // Si empieza con 1 o 2 y el segundo dígito es 0-9, probablemente es piso 10-29
        // Ejemplo: 1001 -> piso 10, 1502 -> piso 15, 2001 -> piso 20
        if ($primerDigito >= 1 && $segundoDigito >= 0) {
            return substr($num, 0, 2); // Asumir pisos de 2 dígitos
        }
        return substr($num, 0, 1);
    } else {
        // 5+ dígitos: tomar primeros 2 como piso
        return substr($num, 0, 2);
    }
}