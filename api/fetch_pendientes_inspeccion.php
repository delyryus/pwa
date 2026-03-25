<?php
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

$filtro = isset($_GET['filtro']) ? $_GET['filtro'] : 'hoy';

$fechaInicio = date('Y-m-d');
$fechaFin = date('Y-m-d');

switch($filtro) {
    case 'ayer':
        $fechaInicio = date('Y-m-d', strtotime('-1 day'));
        $fechaFin = date('Y-m-d', strtotime('-1 day'));
        break;
    case 'semana':
        $fechaInicio = date('Y-m-d', strtotime('monday this week'));
        $fechaFin = date('Y-m-d');
        break;
    case 'mes':
        $fechaInicio = date('Y-m-01');
        $fechaFin = date('Y-m-d');
        break;
}

try {
    // Obtener asignaciones completadas que NO tienen inspección
    // ACTUALIZADO: incluir comentario_camarista y fotos_limpieza
    $pendientes = $db->fetchAll(
        "SELECT a.id, a.habitacion, a.hora_inicio, a.hora_fin, a.fecha,
                a.comentario_camarista, a.fotos_limpieza,
                a.hora_inicio_real, a.hora_fin_real,
                c.id as camarista_id, c.nombre, c.apellido
         FROM asignaciones a
         INNER JOIN camaristas c ON a.camarista_id = c.id
         LEFT JOIN inspecciones_calidad i ON a.id = i.asignacion_id
         WHERE a.estado = 'completada'
         AND a.fecha BETWEEN ? AND ?
         AND i.id IS NULL
         ORDER BY a.fecha DESC, a.hora_fin DESC",
        array($fechaInicio, $fechaFin)
    );
} catch (Exception $e) {
    echo json_encode(array(
        'success' => true,
        'pendientes' => array()
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$formatted = array();
foreach($pendientes as $p) {
    // Parsear fotos_limpieza (viene como JSON string)
    $fotos = array();
    if (!empty($p['fotos_limpieza'])) {
        $decoded = json_decode($p['fotos_limpieza'], true);
        if (is_array($decoded)) {
            $fotos = $decoded;
        }
    }
    
    $formatted[] = array(
        'id' => $p['id'],
        'habitacion' => $p['habitacion'],
        'camarista_id' => $p['camarista_id'],
        'camarista' => $p['nombre'] . ' ' . ($p['apellido'] ?: ''),
        'fecha' => date('d/m/Y', strtotime($p['fecha'])),
        'hora_inicio' => substr($p['hora_inicio'], 0, 5),
        'hora_fin' => substr($p['hora_fin'], 0, 5),
        'hora_inicio_real' => $p['hora_inicio_real'] ? substr($p['hora_inicio_real'], 0, 5) : null,
        'hora_fin_real' => $p['hora_fin_real'] ? substr($p['hora_fin_real'], 0, 5) : null,
        'comentario_camarista' => $p['comentario_camarista'] ?: '',
        'fotos_limpieza' => $fotos
    );
}

echo json_encode(array(
    'success' => true,
    'pendientes' => $formatted
), JSON_UNESCAPED_UNICODE);