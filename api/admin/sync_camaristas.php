<?php
/**
 * api/admin/sync_camaristas.php
 * Sincroniza usuarios con rol camarista a la tabla camaristas
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Sin permisos'));
    exit;
}

$db = Database::getInstance();

// Colores disponibles para asignar
$colores = array('#3498db','#e74c3c','#2ecc71','#9b59b6','#f39c12','#1abc9c','#e91e63','#00bcd4','#ff5722','#607d8b');

$created = 0;
$updated = 0;
$deactivated = 0;

// 1. Buscar usuarios con rol camarista (rol_id=3) que NO tengan registro en camaristas
$nuevos = $db->fetchAll(
    "SELECT u.* FROM usuarios u 
     WHERE u.rol_id = 3 AND u.activo = 1 
     AND NOT EXISTS (SELECT 1 FROM camaristas c WHERE c.usuario_id = u.id)"
);

foreach ($nuevos as $u) {
    $result = $db->insert('camaristas', array(
        'usuario_id' => $u['id'],
        'nombre' => $u['nombre'],
        'apellido' => isset($u['apellido']) ? $u['apellido'] : '',
        'email' => isset($u['email']) ? $u['email'] : null,
        'hotel_id' => isset($u['hotel_id']) ? $u['hotel_id'] : 1,
        'turno' => 'AM',
        'color' => $colores[array_rand($colores)],
        'activo' => 1
    ));
    if ($result) $created++;
}

// 2. Actualizar datos de camaristas existentes vinculados a usuarios
$existentes = $db->fetchAll(
    "SELECT c.id, c.usuario_id, u.nombre, u.apellido, u.email, u.hotel_id, u.rol_id, u.activo as user_activo
     FROM camaristas c
     INNER JOIN usuarios u ON c.usuario_id = u.id"
);

foreach ($existentes as $e) {
    $nuevoActivo = ($e['rol_id'] == 3 && $e['user_activo'] == 1) ? 1 : 0;
    
    $result = $db->update('camaristas', array(
        'nombre' => $e['nombre'],
        'apellido' => isset($e['apellido']) ? $e['apellido'] : '',
        'email' => isset($e['email']) ? $e['email'] : null,
        'hotel_id' => isset($e['hotel_id']) ? $e['hotel_id'] : 1,
        'activo' => $nuevoActivo
    ), 'id = ?', array($e['id']));
    
    if ($result !== false) {
        if ($nuevoActivo == 0) {
            $deactivated++;
        } else {
            $updated++;
        }
    }
}

// 3. Obtener lista actualizada de camaristas
$camaristas = $db->fetchAll(
    "SELECT c.*, u.username 
     FROM camaristas c 
     LEFT JOIN usuarios u ON c.usuario_id = u.id 
     WHERE c.activo = 1 
     ORDER BY c.nombre"
);

echo json_encode(array(
    'success' => true,
    'message' => "Sincronización completada: $created creados, $updated actualizados, $deactivated desactivados",
    'stats' => array(
        'created' => $created,
        'updated' => $updated,
        'deactivated' => $deactivated,
        'total_activas' => count($camaristas)
    ),
    'camaristas' => $camaristas
));