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

$fechaInicio = date('Y-m-d 00:00:00');
$fechaFin = date('Y-m-d 23:59:59');

switch($filtro) {
    case 'ayer':
        $fechaInicio = date('Y-m-d 00:00:00', strtotime('-1 day'));
        $fechaFin = date('Y-m-d 23:59:59', strtotime('-1 day'));
        break;
    case 'semana':
        $fechaInicio = date('Y-m-d 00:00:00', strtotime('monday this week'));
        break;
    case 'mes':
        $fechaInicio = date('Y-m-01 00:00:00');
        break;
}

try {
    // ACTUALIZADO: incluir comentario_camarista y fotos_limpieza de la asignación
    $inspecciones = $db->fetchAll(
        "SELECT i.*, 
                c.nombre as camarista_nombre, 
                c.apellido as camarista_apellido,
                a.comentario_camarista,
                a.fotos_limpieza
         FROM inspecciones_calidad i
         LEFT JOIN camaristas c ON i.camarista_id = c.id
         LEFT JOIN asignaciones a ON i.asignacion_id = a.id
         WHERE i.fecha_inspeccion BETWEEN ? AND ?
         ORDER BY i.fecha_inspeccion DESC",
        array($fechaInicio, $fechaFin)
    );
} catch (Exception $e) {
    echo json_encode(array(
        'success' => true,
        'inspecciones' => array(),
        'stats' => array('total' => 0, 'aprobadas' => 0, 'rechazadas' => 0, 'promedio' => 0),
        'message' => 'No hay inspecciones registradas'
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$formatted = array();
foreach($inspecciones as $i) {
    $problemas = array();
    if($i['problemas_encontrados']) {
        $codigos = explode(',', $i['problemas_encontrados']);
        foreach($codigos as $codigo) {
            try {
                $desc = $db->fetchColumn(
                    "SELECT descripcion FROM problemas_calidad WHERE codigo = ?",
                    array(trim($codigo))
                );
                if($desc) $problemas[] = $desc;
            } catch (Exception $e) {
                // Ignorar si tabla no existe
            }
        }
    }
    
    // Parsear fotos_limpieza
    $fotosLimpieza = array();
    if (!empty($i['fotos_limpieza'])) {
        $decoded = json_decode($i['fotos_limpieza'], true);
        if (is_array($decoded)) {
            $fotosLimpieza = $decoded;
        }
    }
    
    $formatted[] = array(
        'id' => $i['id'],
        'habitacion' => $i['habitacion'],
        'camarista' => $i['camarista_nombre'] ? $i['camarista_nombre'] . ' ' . ($i['camarista_apellido'] ?: '') : null,
        'inspector' => $i['inspector'],
        'fecha' => date('d/m/Y H:i', strtotime($i['fecha_inspeccion'])),
        'resultado' => $i['resultado'],
        'puntuacion' => $i['puntuacion'],
        'observaciones' => $i['observaciones'],
        'problemas' => $problemas,
        'requiere_reentrenamiento' => $i['requiere_reentrenamiento'],
        'comentario_camarista' => $i['comentario_camarista'] ?: '',
        'fotos_limpieza' => $fotosLimpieza
    );
}

$stats = array(
    'total' => count($inspecciones),
    'aprobadas' => 0,
    'rechazadas' => 0,
    'promedio' => 0
);

$sumaPuntuacion = 0;
foreach($inspecciones as $i) {
    if($i['resultado'] === 'APROBADA') $stats['aprobadas']++;
    else $stats['rechazadas']++;
    $sumaPuntuacion += $i['puntuacion'];
}

if(count($inspecciones) > 0) {
    $stats['promedio'] = round($sumaPuntuacion / count($inspecciones), 1);
}

echo json_encode(array(
    'success' => true,
    'inspecciones' => $formatted,
    'stats' => $stats
), JSON_UNESCAPED_UNICODE);