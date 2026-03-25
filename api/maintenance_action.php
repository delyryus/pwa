<?php
/**
 * api/maintenance_action.php - Acciones sobre tickets de mantenimiento
 */

// Asegurar JSON en todas las respuestas
header('Content-Type: application/json; charset=utf-8');

// Limpiar cualquier salida anterior
ob_clean();

// Configurar reporte de errores
error_reporting(E_ALL);
ini_set('display_errors', '1');

// Manejo de errores FATALES
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null && (in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_CORE_WARNING, E_COMPILE_WARNING]))) {
        ob_clean(); // Limpiar cualquier salida anterior
        http_response_code(500);
        echo json_encode(array(
            'success' => false,
            'error' => 'Error Fatal PHP: ' . trim($error['message']),
            'file' => $error['file'],
            'line' => $error['line'],
            'type' => $error['type']
        ));
        exit;
    }
});

// Manejo de errores global - captura TODOS los tipos
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    // No mostrar errores deprecados
    if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
        return true;
    }
    
    ob_clean(); // Limpiar buffer de salida previo
    http_response_code(500);
    echo json_encode(array(
        'success' => false,
        'error' => trim($errstr),
        'file' => $errfile,
        'line' => $errline,
        'errno' => $errno
    ));
    exit;
}, E_ALL);

try {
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

    // Soportar tanto JSON como FormData
    $data = array();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
        // JSON input
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
    } else {
        // FormData: usar $_POST directamente
        $data = $_POST;
    }

    if (!$data) {
        echo json_encode(array('success' => false, 'error' => 'Datos invalidos'));
        exit;
    }

    $action = isset($data['action']) ? $data['action'] : '';

    // CREAR TICKET
    if ($action === 'create') {
        $room = isset($data['room']) ? trim($data['room']) : '';
        $code = isset($data['code']) ? trim($data['code']) : '';
        $remarks = isset($data['remarks']) ? trim($data['remarks']) : '';
        $priority = isset($data['priority']) ? intval($data['priority']) : 5;
        $tecnicoId = isset($data['tecnico_id']) && $data['tecnico_id'] ? intval($data['tecnico_id']) : null;
        $prioridadTexto = isset($data['prioridad']) ? $data['prioridad'] : 'MEDIA';
        
        if (!$room || !$code) {
            echo json_encode(array('success' => false, 'error' => 'Habitacion y codigo son requeridos'));
            exit;
        }
        
        // Validar prioridad
        $prioridadesValidas = array('BAJA', 'MEDIA', 'ALTA', 'URGENTE');
        if (!in_array($prioridadTexto, $prioridadesValidas)) {
            $prioridadTexto = 'MEDIA';
        }
        
        // Procesar foto si viene en FormData
        $fotoProblema = null;
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            try {
                // Crear directorio si no existe
                $uploadDir = __DIR__ . '/../uploads/mantenimiento';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                // Generar nombre único para la foto
                $extension = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
                $fotoNombre = 'mnt_' . $room . '_' . time() . '.' . $extension;
                $fotoPath = $uploadDir . '/' . $fotoNombre;
                
                // Validar tipo de archivo
                $tiposPermitidos = array('jpg', 'jpeg', 'png', 'gif', 'webp');
                $extension = strtolower($extension);
                if (!in_array($extension, $tiposPermitidos)) {
                    throw new Exception('Tipo de archivo no permitido');
                }
                
                // Mover archivo
                if (!move_uploaded_file($_FILES['foto']['tmp_name'], $fotoPath)) {
                    throw new Exception('Error al guardar la foto');
                }
                
                $fotoProblema = $fotoNombre;
                
            } catch (Exception $e) {
                error_log("[Maintenance] Error guardando foto: " . $e->getMessage());
                // No fallar por la foto, continuar sin ella
            }
        }
        
        try {
            $db->execute(
                "INSERT INTO room_maintenance 
                 (room_number, reason_code, description, status, priority, prioridad_texto, 
                  reported_time, reported_by, tecnico_id, cost, foto_problema) 
                 VALUES (?, ?, ?, 'UNRESOLVED', ?, ?, NOW(), ?, ?, 0, ?)",
                array($room, $code, $remarks, $priority, $prioridadTexto, $user['nombre'], $tecnicoId, $fotoProblema)
            );
            
            // Enviar notificacion polling al tecnico si fue asignado
            if ($tecnicoId) {
                enviarNotificacionTecnicoPolling($db, $tecnicoId, $room, $code, $prioridadTexto);
            }
            
            echo json_encode(array(
                'success' => true,
                'message' => 'Ticket creado exitosamente',
                'foto' => $fotoProblema
            ));
        } catch (Exception $e) {
            echo json_encode(array('success' => false, 'error' => 'Error al crear ticket: ' . $e->getMessage()));
        }
        exit;
    }

    // RESOLVER TICKET
    if ($action === 'resolve') {
        $room = isset($data['room']) ? trim($data['room']) : '';
        $code = isset($data['code']) ? trim($data['code']) : '';
        $notes = isset($data['notes']) ? trim($data['notes']) : '';
        $cost = isset($data['cost']) ? floatval($data['cost']) : 0;
        
        if (!$room || !$code) {
            echo json_encode(array('success' => false, 'error' => 'Habitacion y codigo son requeridos'));
            exit;
        }
        
        try {
            // Buscar ticket pendiente
            $ticket = $db->fetchOne(
                "SELECT id FROM room_maintenance 
                 WHERE room_number = ? AND reason_code = ? AND status = 'UNRESOLVED' 
                 ORDER BY reported_time DESC LIMIT 1",
                array($room, $code)
            );
            
            if (!$ticket) {
                echo json_encode(array('success' => false, 'error' => 'Ticket no encontrado'));
                exit;
            }
            
            $db->execute(
                "UPDATE room_maintenance 
                 SET status = 'RESOLVED', 
                     resolved_time = NOW(), 
                     resolved_by = ?,
                     notes = ?,
                     cost = ?
                 WHERE id = ?",
                array($user['nombre'], $notes, $cost, $ticket['id'])
            );
            
            echo json_encode(array(
                'success' => true,
                'message' => 'Ticket resuelto exitosamente'
            ));
        } catch (Exception $e) {
            echo json_encode(array('success' => false, 'error' => 'Error al resolver ticket: ' . $e->getMessage()));
        }
        exit;
    }

    // ACTUALIZAR ESTADO
    if ($action === 'update_status') {
        $id = isset($data['id']) ? intval($data['id']) : 0;
        $status = isset($data['status']) ? $data['status'] : '';
        
        if (!$id || !$status) {
            echo json_encode(array('success' => false, 'error' => 'ID y estado requeridos'));
            exit;
        }
        
        try {
            if ($status === 'RESOLVED') {
                $db->execute(
                    "UPDATE room_maintenance 
                     SET status = 'RESOLVED', resolved_time = NOW(), resolved_by = ? 
                     WHERE id = ?",
                    array($user['nombre'], $id)
                );
            } else {
                $db->execute(
                    "UPDATE room_maintenance SET status = ? WHERE id = ?",
                    array($status, $id)
                );
            }
            
            echo json_encode(array(
                'success' => true,
                'message' => 'Estado actualizado'
            ));
        } catch (Exception $e) {
            echo json_encode(array('success' => false, 'error' => 'Error: ' . $e->getMessage()));
        }
        exit;
    }

    echo json_encode(array('success' => false, 'error' => 'Accion no valida'));

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array(
        'success' => false,
        'error' => 'Error interno: ' . $e->getMessage()
    ));
}

/**
 * Enviar notificación al técnico via HTTP Polling
 * Reemplaza el antiguo sistema de Web Push que no funciona con Cloudflare Tunnels
 */
function enviarNotificacionTecnicoPolling($db, $tecnicoId, $room, $code, $prioridad) {
    try {
        // Obtener usuario_id del técnico
        $tecnico = $db->fetchOne(
            "SELECT usuario_id FROM tecnicos_mantenimiento WHERE id = ?",
            array($tecnicoId)
        );
        
        if (!$tecnico || !$tecnico['usuario_id']) {
            return;
        }
        
        // Descripción del código
        $codigoDesc = $db->fetchColumn(
            "SELECT descripcion FROM codigos_mantenimiento WHERE codigo = ?",
            array($code)
        );
        
        $titulo = 'Nuevo Ticket Asignado';
        $descripcion = "Hab. {$room} - " . ($codigoDesc ? $codigoDesc : $code) . " [{$prioridad}]";
        
        // Crear directorio de notificaciones si no existe
        $filepath = __DIR__ . '/../temp/notifications/tecnico_' . intval($tecnicoId) . '.json';
        $dirpath = dirname($filepath);
        if (!is_dir($dirpath)) {
            mkdir($dirpath, 0755, true);
        }
        
        // Estructura de notificación (ARRAY)
        $notification = array(
            'type' => 'ticket_assigned',
            'title' => $titulo,
            'body' => $descripcion,
            'timestamp' => date('Y-m-d H:i:s'),
            'data' => array(
                'room' => $room,
                'code' => $code,
                'prioridad' => $prioridad,
                'url' => '/mis_tickets.php',
                'tecnico_id' => $tecnicoId
            )
        );
        
        // Guardar como array (polling endpoint espera array)
        file_put_contents($filepath, json_encode(array($notification), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
    } catch (Exception $e) {
        // Silenciosamente ignorar errores en notificaciones
    }
}

/**
 * Funcion antigua para enviar notificacion push al tecnico (DEPRECADA - mantener por compatibilidad)
 * @deprecated Usar enviarNotificacionTecnicoPolling() en su lugar
 */
function enviarNotificacionTecnico($db, $tecnicoId, $room, $code, $prioridad) {
    try {
        $pushFile = __DIR__ . '/../includes/PushNotification.php';
        if (!file_exists($pushFile)) {
            return;
        }
        
        require_once $pushFile;
        
        $codigoDesc = $db->fetchColumn(
            "SELECT descripcion FROM codigos_mantenimiento WHERE codigo = ?",
            array($code)
        );
        
        $push = new PushNotification();
        
        // Buscar usuario_id del técnico
        $tecnico = $db->fetchOne(
            "SELECT usuario_id FROM tecnicos_mantenimiento WHERE id = ?",
            array($tecnicoId)
        );
        
        if ($tecnico && $tecnico['usuario_id']) {
            $push->sendToUser(
                $tecnico['usuario_id'],
                'Nuevo Ticket Asignado',
                "Hab. {$room} - " . ($codigoDesc ? $codigoDesc : $code) . " [{$prioridad}]",
                array(
                    'type' => 'nuevo_ticket',
                    'room' => $room,
                    'code' => $code,
                    'prioridad' => $prioridad,
                    'url' => '/mis_tickets.php',
                    'requireInteraction' => ($prioridad === 'URGENTE' || $prioridad === 'ALTA')
                )
            );
        }
    } catch (Exception $e) {
        error_log('Error push tecnico: ' . $e->getMessage());
    }
}
?>