<?php
/**
 * Sincronizador de Técnicos
 * Sincroniza todos los usuarios con rol de técnico a la tabla tecnicos_mantenimiento
 * Ejecutar una sola vez para sincronizar técnicos ya existentes
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();

// Verificar autenticación y permisos
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'No autenticado'));
    exit;
}

if (!$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Solo administradores pueden ejecutar esta sincronización'));
    exit;
}

$db = Database::getInstance();

try {
    // Obtener ID del rol técnico
    $rolTecnico = $db->fetchOne(
        "SELECT id FROM roles WHERE nombre IN ('tecnico_mantenimiento', 'tecnico', 'maintenance_technician')"
    );
    
    if (!$rolTecnico) {
        echo json_encode(array(
            'success' => false,
            'error' => 'No se encontró el rol de técnico',
            'sincroni' => 0
        ));
        exit;
    }
    
    $tecnicoRolId = $rolTecnico['id'];
    
    // Obtener todos los usuarios con rol de técnico que están activos
    $usuarios = $db->fetchAll(
        "SELECT u.id, u.nombre, u.apellido, u.email, u.hotel_id, u.activo
         FROM usuarios u
         WHERE u.rol_id = ? AND u.activo = 1
         ORDER BY u.nombre, u.apellido",
        array($tecnicoRolId)
    );
    
    $sincronizados = 0;
    $yaExistentes = 0;
    $errores = array();
    
    foreach ($usuarios as $usuario) {
        // Verificar si ya existe en tecnicos_mantenimiento
        $existe = $db->fetchOne(
            "SELECT id FROM tecnicos_mantenimiento WHERE usuario_id = ?",
            array($usuario['id'])
        );
        
        if ($existe) {
            $yaExistentes++;
        } else {
            // Insertar en tecnicos_mantenimiento
            try {
                $db->execute(
                    "INSERT INTO tecnicos_mantenimiento (usuario_id, nombre, apellido, email, hotel_id, activo) 
                     VALUES (?, ?, ?, ?, ?, 1)",
                    array(
                        $usuario['id'],
                        $usuario['nombre'],
                        $usuario['apellido'],
                        $usuario['email'],
                        $usuario['hotel_id'] ?: 1
                    )
                );
                $sincronizados++;
            } catch (Exception $e) {
                $errores[] = "Error sincronizando usuario {$usuario['id']} ({$usuario['nombre']} {$usuario['apellido']}): " . $e->getMessage();
            }
        }
    }
    
    // Log de la sincronización
    $db->insert('logs_sistema', array(
        'usuario_id' => $auth->getUser()['id'],
        'accion' => 'sync_tecnicos_masivo',
        'entidad' => 'tecnicos_mantenimiento',
        'datos_nuevos' => json_encode(array(
            'sincronizados' => $sincronizados,
            'ya_existentes' => $yaExistentes,
            'errores' => count($errores)
        )),
        'ip' => $_SERVER['REMOTE_ADDR']
    ));
    
    echo json_encode(array(
        'success' => true,
        'message' => 'Sincronización completada',
        'sincronizados' => $sincronizados,
        'ya_existentes' => $yaExistentes,
        'total_tecnicos' => count($usuarios),
        'errores' => $errores
    ));
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array(
        'success' => false,
        'error' => $e->getMessage()
    ));
}
?>
