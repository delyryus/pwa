<?php
/**
 * API para gestión de usuarios
 * MODIFICADO: Sincroniza datos con tabla camaristas cuando rol = camarista
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';
require_once __DIR__ . '/../../includes/Config.php';
require_once __DIR__ . '/../../includes/LicenseValidator.php';

$auth = Auth::getInstance();

// Verificar autenticación y permisos
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'No autenticado'));
    exit;
}

if (!$auth->isAdmin() && !$auth->isSupervisor()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Sin permisos'));
    exit;
}

$db = Database::getInstance();

// Inicializar validador de licencia
$licenseKeyResult = $db->fetchOne(
    "SELECT setting_value FROM system_settings WHERE setting_key = 'license_key'",
    array()
);
$licenseKey = $licenseKeyResult ? $licenseKeyResult['setting_value'] : '';
$licenseValidator = new LicenseValidator($licenseKey, LICENSE_SERVER, $db);

$method = $_SERVER['REQUEST_METHOD'];




// Override de método para IIS-friendly (POST + _method=DELETE)
if ($method === 'POST' && isset($_POST['_method'])) {
    $override = strtoupper(trim($_POST['_method']));
    if ($override === 'DELETE') $method = 'DELETE';
}

// Obtener ID del rol camarista
$rolCamarista = $db->fetchOne("SELECT id FROM roles WHERE nombre = 'camarista'");
$camaristaRolId = $rolCamarista ? $rolCamarista['id'] : 3;

// Obtener ID del rol técnico de mantenimiento
// Buscar directo por rol_id 5 (principales) o por nombre si existe
$tecnicoRolId = 5;

// Verificar si existe el rol 5
$rolTecnico = $db->fetchOne("SELECT id, nombre FROM roles WHERE id = 5");
if (!$rolTecnico) {
    // Si no existe rol_id 5, buscar por nombre
    $rolTecnico = $db->fetchOne("SELECT id, nombre FROM roles WHERE nombre IN ('tecnico_mantenimiento', 'tecnico', 'maintenance_technician', 'mantenimiento')");
    $tecnicoRolId = $rolTecnico ? $rolTecnico['id'] : null;
}

try {
    switch ($method) {
        case 'GET':
            // Acción especial: diagnóstico
            if (isset($_GET['action']) && $_GET['action'] === 'diagnostico_tecnicos' && $auth->isAdmin()) {
                // Obtener todos los roles (sin group by complejo)
                $roles = $db->fetchAll(
                    "SELECT id, nombre FROM roles ORDER BY nombre"
                );
                
                // Contar usuarios por rol
                if (is_array($roles)) {
                    foreach ($roles as &$role) {
                        $count = $db->fetchOne(
                            "SELECT COUNT(*) as cnt FROM usuarios WHERE rol_id = ?",
                            array($role['id'])
                        );
                        $role['usuario_count'] = $count ? $count['cnt'] : 0;
                    }
                }
                
                // Obtener todos los usuarios técnicos (rol_id = 5)
                $usuariosTecnicos = $db->fetchAll(
                    "SELECT u.id, u.username, u.nombre, u.apellido, u.email, u.rol_id, 5 as rol_nombre, u.activo
                     FROM usuarios u
                     WHERE u.rol_id = 5
                     ORDER BY u.nombre, u.apellido"
                );
                
                // Obtener técnicos en tabla tecnicos_mantenimiento
                $tecnicosMantenimiento = $db->fetchAll(
                    "SELECT id, usuario_id, nombre, apellido, email, activo
                     FROM tecnicos_mantenimiento
                     ORDER BY nombre, apellido"
                );
                
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(array(
                    'success' => true,
                    'roles' => is_array($roles) ? $roles : array(),
                    'rol_tecnico' => array('id' => 5, 'nombre' => 'mantenimiento'),
                    'usuarios_tecnicos' => is_array($usuariosTecnicos) ? $usuariosTecnicos : array(),
                    'tecnicos_mantenimiento' => is_array($tecnicosMantenimiento) ? $tecnicosMantenimiento : array()
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            // Acción especial: sincronizar tehnicos existentes
            if (isset($_GET['action']) && $_GET['action'] === 'sync_technicians') {
                
                // Obtener todos los usuarios técnicos (rol_id = 5)
                $usuariosTecnicos = $db->fetchAll(
                    "SELECT u.id, u.nombre, u.apellido, u.email, u.hotel_id, u.activo
                     FROM usuarios u
                     WHERE u.rol_id = 5
                     ORDER BY u.nombre, u.apellido"
                );
                
                $sincronizados = 0;
                $yaExistentes = 0;
                $errores = array();
                
                if (is_array($usuariosTecnicos) && count($usuariosTecnicos) > 0) {
                    foreach ($usuariosTecnicos as $usuario) {
                        $existe = $db->fetchOne(
                            "SELECT id FROM tecnicos_mantenimiento WHERE usuario_id = ?",
                            array($usuario['id'])
                        );
                        
                        if ($existe) {
                            $yaExistentes++;
                        } else {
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
                                $errores[] = array(
                                    'usuario_id' => $usuario['id'],
                                    'nombre' => $usuario['nombre'],
                                    'error' => $e->getMessage()
                                );
                            }
                        }
                    }
                }
                
                // Log
                if ($auth->isAuthenticated()) {
                    $db->insert('logs_sistema', array(
                        'usuario_id' => $auth->getUser()['id'],
                        'accion' => 'sync_tecnicos_masivo',
                        'entidad' => 'tecnicos_mantenimiento',
                        'datos_nuevos' => json_encode(array(
                            'sincronizados' => intval($sincronizados),
                            'ya_existentes' => intval($yaExistentes),
                            'total_encontrados' => count($usuariosTecnicos)
                        )),
                        'ip' => $_SERVER['REMOTE_ADDR']
                    ));
                }
                
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(array(
                    'success' => true,
                    'message' => 'Sincronización completada',
                    'sincronizados' => intval($sincronizados),
                    'ya_existentes' => intval($yaExistentes),
                    'total_tecnicos' => intval(count($usuariosTecnicos)),
                    'errores' => $errores
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            // Listar usuarios con datos de camarista
            $usuarios = $db->fetchAll(
                "SELECT u.id, u.username, u.email, u.nombre, u.apellido, u.rol_id, 
                        r.nombre as rol_nombre, u.hotel_id, h.nombre as hotel_nombre,
                        u.activo, u.ultimo_acceso, u.fecha_creacion,
                        c.turno as camarista_turno, c.seccion as camarista_seccion, c.color as camarista_color
                 FROM usuarios u 
                 INNER JOIN roles r ON u.rol_id = r.id 
                 LEFT JOIN hoteles h ON u.hotel_id = h.id 
                 LEFT JOIN camaristas c ON c.usuario_id = u.id
                 ORDER BY u.nombre, u.apellido"
            );
            
            echo json_encode(array('success' => true, 'usuarios' => $usuarios));
            break;
            
        case 'POST':
            // Acción especial: limpiar tablas
            if (isset($_GET['action']) && $_GET['action'] === 'limpiar_tablas' && $auth->isAdmin()) {
                $input = json_decode(file_get_contents('php://input'), true);
                $tabla = isset($input['tabla']) ? $input['tabla'] : '';
                
                $tablas_limpiadas = array();
                $registros_eliminados = 0;
                
                try {
                    if ($tabla === 'asignaciones' || $tabla === 'ambas') {
                        // Limpiar tabla asignaciones
                        $result = $db->execute("DELETE FROM asignaciones");
                        $db->execute("ALTER TABLE asignaciones AUTO_INCREMENT = 1");
                        $tablas_limpiadas[] = 'asignaciones';
                        $registros_eliminados++;
                    }
                    
                    if ($tabla === 'room_maintenance' || $tabla === 'ambas') {
                        // Limpiar tabla room_maintenance (tickets de mantenimiento)
                        $result = $db->execute("DELETE FROM room_maintenance");
                        $db->execute("ALTER TABLE room_maintenance AUTO_INCREMENT = 1");
                        $tablas_limpiadas[] = 'room_maintenance';
                        $registros_eliminados++;
                    }
                    
                    // Log
                    $db->insert('logs_sistema', array(
                        'usuario_id' => $auth->getUser()['id'],
                        'accion' => 'limpiar_tablas',
                        'entidad' => 'base_datos',
                        'datos_nuevos' => json_encode(array(
                            'tablas_limpiadas' => $tablas_limpiadas,
                            'tabla_solicitada' => $tabla
                        )),
                        'ip' => $_SERVER['REMOTE_ADDR']
                    ));
                    
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(array(
                        'success' => true,
                        'message' => 'Tablas limpiadas exitosamente',
                        'tablas_limpiadas' => $tablas_limpiadas,
                        'registros_eliminados' => $registros_eliminados
                    ), JSON_UNESCAPED_UNICODE);
                    exit;
                    
                } catch (Exception $e) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(array(
                        'success' => false,
                        'error' => 'Error al limpiar tablas: ' . $e->getMessage()
                    ), JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
            
            // Crear o actualizar usuario
            $input = json_decode(file_get_contents('php://input'), true);
            
            $id = isset($input['id']) ? intval($input['id']) : 0;
            $nombre = isset($input['nombre']) ? trim($input['nombre']) : '';
            $apellido = isset($input['apellido']) ? trim($input['apellido']) : '';
            $username = isset($input['username']) ? trim($input['username']) : '';
            $email = isset($input['email']) ? trim($input['email']) : null;
            $password = isset($input['password']) ? $input['password'] : '';
            $rol_id = isset($input['rol_id']) ? intval($input['rol_id']) : 0;
            $hotel_id = isset($input['hotel_id']) && $input['hotel_id'] ? intval($input['hotel_id']) : null;
            $activo = isset($input['activo']) ? ($input['activo'] ? 1 : 0) : 1;
            
            // Campos de camarista
            $turno = isset($input['turno']) ? trim($input['turno']) : 'AM';
            $seccion = isset($input['seccion']) ? trim($input['seccion']) : '';
            $color = isset($input['color']) ? trim($input['color']) : '#3498db';
            
            // Validaciones
            if (empty($nombre) || empty($apellido) || empty($username) || $rol_id <= 0) {
                echo json_encode(array('success' => false, 'error' => 'Campos requeridos incompletos'));
                exit;
            }
            
            // Verificar username único
            $existing = $db->fetchOne(
                "SELECT id FROM usuarios WHERE username = ? AND id != ?",
                array($username, $id)
            );
            
            if ($existing) {
                echo json_encode(array('success' => false, 'error' => 'El nombre de usuario ya existe'));
                exit;
            }
            
            if ($id > 0) {
                // ========================================
                // ACTUALIZAR USUARIO EXISTENTE
                // ========================================
                $data = array(
                    'nombre' => $nombre,
                    'apellido' => $apellido,
                    'username' => $username,
                    'email' => $email,
                    'rol_id' => $rol_id,
                    'hotel_id' => $hotel_id,
                    'activo' => $activo
                );
                
                // Solo actualizar password si se proporciona
                if (!empty($password)) {
                    $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                }
                
                $db->update('usuarios', $data, 'id = ?', array($id));
                
                // ----------------------------------------
                // Sincronizar con tabla camaristas
                // ----------------------------------------
                if ($rol_id == $camaristaRolId) {
                    // Es camarista: crear o actualizar registro
                    $existeCamarista = $db->fetchOne(
                        "SELECT id FROM camaristas WHERE usuario_id = ?",
                        array($id)
                    );
                    
                    if ($existeCamarista) {
                        // Actualizar camarista existente
                        $db->execute(
                            "UPDATE camaristas 
                             SET nombre = ?, apellido = ?, email = ?, turno = ?, seccion = ?, color = ?, activo = ?, hotel_id = ?
                             WHERE usuario_id = ?",
                            array($nombre, $apellido, $email, $turno, $seccion, $color, $activo, $hotel_id ?: 1, $id)
                        );
                    } else if ($activo == 1) {
                        // Crear nuevo registro de camarista
                        $db->execute(
                            "INSERT INTO camaristas (usuario_id, nombre, apellido, email, turno, seccion, color, hotel_id, activo) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)",
                            array($id, $nombre, $apellido, $email, $turno, $seccion, $color, $hotel_id ?: 1)
                        );
                    }
                } else {
                    // Ya no es camarista: desactivar registro si existe
                    $db->execute(
                        "UPDATE camaristas SET activo = 0 WHERE usuario_id = ?",
                        array($id)
                    );
                }
                
                // ----------------------------------------
                // Sincronizar con tabla técnicos_mantenimiento
                // ----------------------------------------
                if ($tecnicoRolId && $rol_id == $tecnicoRolId) {
                    // Es técnico de mantenimiento: crear o actualizar registro
                    $existeTecnico = $db->fetchOne(
                        "SELECT id FROM tecnicos_mantenimiento WHERE usuario_id = ?",
                        array($id)
                    );
                    
                    if ($existeTecnico) {
                        // Actualizar técnico existente
                        $db->execute(
                            "UPDATE tecnicos_mantenimiento 
                             SET nombre = ?, apellido = ?, email = ?, activo = ?, hotel_id = ?
                             WHERE usuario_id = ?",
                            array($nombre, $apellido, $email, $activo, $hotel_id ?: 1, $id)
                        );
                    } else if ($activo == 1) {
                        // Crear nuevo registro de técnico
                        $db->execute(
                            "INSERT INTO tecnicos_mantenimiento (usuario_id, nombre, apellido, email, hotel_id, activo) 
                             VALUES (?, ?, ?, ?, ?, 1)",
                            array($id, $nombre, $apellido, $email, $hotel_id ?: 1)
                        );
                    }
                } else if ($tecnicoRolId) {
                    // Ya no es técnico: desactivar registro si existe
                    $db->execute(
                        "UPDATE tecnicos_mantenimiento SET activo = 0 WHERE usuario_id = ?",
                        array($id)
                    );
                }
                
                // Log
                $db->insert('logs_sistema', array(
                    'usuario_id' => $auth->getUser()['id'],
                    'accion' => 'usuario_actualizado',
                    'entidad' => 'usuarios',
                    'entidad_id' => $id,
                    'datos_nuevos' => json_encode(array('username' => $username, 'rol_id' => $rol_id)),
                    'ip' => $_SERVER['REMOTE_ADDR']
                ));
                
                echo json_encode(array('success' => true, 'message' => 'Usuario actualizado', 'id' => $id));
                
            } else {
                // ========================================
                // CREAR NUEVO USUARIO
                // ========================================
                if (empty($password)) {
                    echo json_encode(array('success' => false, 'error' => 'La contraseña es requerida'));
                    exit;
                }
                 // ========================================
                  // Validar límite de usuarios antes de crear
                  // ========================================
                  $validation = $licenseValidator->validateUserCount();
                  if (!$validation['valid']) {
                      http_response_code(403);
                      echo json_encode(array('success' => false, 'error' => $validation['message']));
                      exit;
                  }
                $newId = $db->insert('usuarios', array(
                    'nombre' => $nombre,
                    'apellido' => $apellido,
                    'username' => $username,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'rol_id' => $rol_id,
                    'hotel_id' => $hotel_id,
                    'activo' => $activo
                ));
                
                // ----------------------------------------
                // Si es camarista, crear registro en tabla camaristas
                // ----------------------------------------
                if ($rol_id == $camaristaRolId && $activo == 1) {
                    // Verificar si ya existe (por si hay trigger)
                    $existeCamarista = $db->fetchOne(
                        "SELECT id FROM camaristas WHERE usuario_id = ?",
                        array($newId)
                    );
                    
                    if ($existeCamarista) {
                        // Actualizar con los datos específicos
                        $db->execute(
                            "UPDATE camaristas 
                             SET nombre = ?, apellido = ?, email = ?, turno = ?, seccion = ?, color = ?, activo = 1, hotel_id = ?
                             WHERE usuario_id = ?",
                            array($nombre, $apellido, $email, $turno, $seccion, $color, $hotel_id ?: 1, $newId)
                        );
                    } else {
                        // Crear nuevo registro
                        $db->execute(
                            "INSERT INTO camaristas (usuario_id, nombre, apellido, email, turno, seccion, color, hotel_id, activo) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)",
                            array($newId, $nombre, $apellido, $email, $turno, $seccion, $color, $hotel_id ?: 1)
                        );
                    }
                }
                
                // ----------------------------------------
                // Si es técnico de mantenimiento, crear registro en tabla tecnicos_mantenimiento
                // ----------------------------------------
                if ($tecnicoRolId && $rol_id == $tecnicoRolId && $activo == 1) {
                    // Verificar si ya existe
                    $existeTecnico = $db->fetchOne(
                        "SELECT id FROM tecnicos_mantenimiento WHERE usuario_id = ?",
                        array($newId)
                    );
                    
                    if ($existeTecnico) {
                        // Actualizar con los datos específicos
                        $db->execute(
                            "UPDATE tecnicos_mantenimiento 
                             SET nombre = ?, apellido = ?, email = ?, activo = 1, hotel_id = ?
                             WHERE usuario_id = ?",
                            array($nombre, $apellido, $email, $hotel_id ?: 1, $newId)
                        );
                    } else {
                        // Crear nuevo registro
                        $db->execute(
                            "INSERT INTO tecnicos_mantenimiento (usuario_id, nombre, apellido, email, hotel_id, activo) 
                             VALUES (?, ?, ?, ?, ?, 1)",
                            array($newId, $nombre, $apellido, $email, $hotel_id ?: 1)
                        );
                    }
                }
                
                // Log
                $db->insert('logs_sistema', array(
                    'usuario_id' => $auth->getUser()['id'],
                    'accion' => 'usuario_creado',
                    'entidad' => 'usuarios',
                    'entidad_id' => $newId,
                    'datos_nuevos' => json_encode(array('username' => $username, 'rol_id' => $rol_id)),
                    'ip' => $_SERVER['REMOTE_ADDR']
                ));
                
                echo json_encode(array('success' => true, 'message' => 'Usuario creado', 'id' => $newId));
            }
            break;
            
        case 'DELETE':
            // Soporta tanto GET param como POST body
            $id = isset($_GET['id']) ? intval($_GET['id']) : (isset($_POST['id']) ? intval($_POST['id']) : 0);
            
            if ($id <= 0) {
                echo json_encode(array('success' => false, 'error' => 'ID inválido'));
                exit;
            }
            
            // No permitir eliminar el propio usuario
            if ($id == $auth->getUser()['id']) {
                echo json_encode(array('success' => false, 'error' => 'No puede eliminar su propio usuario'));
                exit;
            }
            
            // Obtener username para log
            $user = $db->fetchOne("SELECT username FROM usuarios WHERE id = ?", array($id));
            
            // Desactivar camarista asociado si existe
            $db->execute("UPDATE camaristas SET activo = 0 WHERE usuario_id = ?", array($id));
            
            // Desactivar técnico de mantenimiento asociado si existe
            $db->execute("UPDATE tecnicos_mantenimiento SET activo = 0 WHERE usuario_id = ?", array($id));
            
            // Eliminar usuario
            $db->delete('usuarios', 'id = ?', array($id));
            
            // Log
            $db->insert('logs_sistema', array(
                'usuario_id' => $auth->getUser()['id'],
                'accion' => 'usuario_eliminado',
                'entidad' => 'usuarios',
                'entidad_id' => $id,
                'datos_anteriores' => json_encode(array('username' => ($user ? $user['username'] : 'N/A'))),
                'ip' => $_SERVER['REMOTE_ADDR']
            ));
            
            echo json_encode(array('success' => true, 'message' => 'Usuario eliminado'));
            break;
            
        default:
            http_response_code(405);
            echo json_encode(array('success' => false, 'error' => 'Método no permitido'));
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => 'Error interno: ' . $e->getMessage()));
}