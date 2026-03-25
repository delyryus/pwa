<?php
/**
 * api/fetch_maintenance.php - Obtener tickets de mantenimiento
 * Incluye fotos de reparación subidas por técnicos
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

// Filtro por status
$status = isset($_GET['status']) ? $_GET['status'] : '';

$whereClause = "WHERE 1=1";
$params = array();

if ($status && $status !== 'ALL') {
    $whereClause .= " AND rm.status = ?";
    $params[] = $status;
}

// Obtener tickets
$tickets = $db->fetchAll(
    "SELECT rm.*, 
            c.descripcion as code_description,
            tm.nombre as tecnico_nombre,
            tm.apellido as tecnico_apellido
     FROM room_maintenance rm
     LEFT JOIN codigos_mantenimiento c ON rm.reason_code = c.codigo
     LEFT JOIN tecnicos_mantenimiento tm ON rm.tecnico_id = tm.id
     $whereClause
     ORDER BY 
        CASE WHEN rm.status = 'IN_PROGRESS' THEN 0 
             WHEN rm.status = 'UNRESOLVED' THEN 1 
             ELSE 2 END,
        rm.reported_time DESC",
    $params
);

// Formatear para compatibilidad
$formattedTickets = array();
foreach ($tickets as $t) {
    // Parsear fotos si existen y asegurar rutas correctas
    $fotos = array();
    if (!empty($t['fotos_reparacion'])) {
        $fotosJson = json_decode($t['fotos_reparacion'], true);
        if (is_array($fotosJson)) {
            foreach ($fotosJson as $foto) {
                // Si la ruta no empieza con / o http, es relativa
                if (!empty($foto) && strpos($foto, 'http') !== 0 && strpos($foto, '/') !== 0) {
                    // Agregar barra inicial para que sea relativa a la raíz del sitio
                    $fotos[] = $foto;
                } else {
                    $fotos[] = $foto;
                }
            }
        }
    }
    
    // Nombre completo del técnico
    $tecnicoNombre = null;
    if (!empty($t['tecnico_nombre'])) {
        $tecnicoNombre = $t['tecnico_nombre'];
        if (!empty($t['tecnico_apellido'])) {
            $tecnicoNombre .= ' ' . $t['tecnico_apellido'];
        }
    }
    
    $formattedTickets[] = array(
        'id' => $t['id'],
        'roomNumber' => $t['room_number'],
        'room' => $t['room_number'],
        'reasonCode' => $t['reason_code'],
        'code' => $t['reason_code'],
        'description' => $t['description'],
        'remarks' => $t['description'],
        'status' => $t['status'],
        'priority' => $t['priority'],
        'prioridadTexto' => isset($t['prioridad_texto']) ? $t['prioridad_texto'] : null,
        'reportedTime' => $t['reported_time'] ? date('d/m/Y H:i', strtotime($t['reported_time'])) : '',
        'startTime' => isset($t['start_time']) && $t['start_time'] ? date('d/m/Y H:i', strtotime($t['start_time'])) : null,
        'hora_inicio_real' => isset($t['hora_inicio_real']) && $t['hora_inicio_real'] ? date('d/m/Y H:i', strtotime($t['hora_inicio_real'])) : null,
        'resolvedTime' => $t['resolved_time'] ? date('d/m/Y H:i', strtotime($t['resolved_time'])) : null,
        'reportedBy' => $t['reported_by'],
        'resolvedBy' => $t['resolved_by'],
        'tecnicoId' => $t['tecnico_id'],
        'tecnicoNombre' => $tecnicoNombre,
        'cost' => $t['cost'],
        'notes' => $t['notes'],
        'comentarioTecnico' => isset($t['comentario_tecnico']) ? $t['comentario_tecnico'] : null,
        'fotosReparacion' => $fotos,
        'foto_problema' => isset($t['foto_problema']) ? $t['foto_problema'] : null,
        'codeDescription' => $t['code_description']
    );
}

// Estadísticas
$stats = array(
    'total' => count($tickets),
    'pending' => 0,
    'resolved' => 0,
    'in_progress' => 0
);

foreach ($tickets as $t) {
    if ($t['status'] === 'RESOLVED') {
        $stats['resolved']++;
    } elseif ($t['status'] === 'IN_PROGRESS') {
        $stats['in_progress']++;
    } else {
        $stats['pending']++;
    }
}

echo json_encode(array(
    'success' => true,
    'tickets' => $formattedTickets,
    'stats' => $stats
), JSON_UNESCAPED_UNICODE);