<?php
/**
 * camaristas.php - CRUD API para camaristas
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

if (!$auth->isSupervisor() && !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

// =======================
// GET - Listar camaristas
// =======================
if ($method === 'GET') {
    try {
        $camaristas = $db->fetchAll(
            "SELECT id, nombre, apellido, turno, seccion, color, telefono, email, activo, usuario_id 
             FROM camaristas where activo ='1'
             ORDER BY activo DESC, nombre ASC"
        );
        
        echo json_encode([
            'success' => true,
            'camaristas' => $camaristas
        ]);
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
    exit;
}

// =======================
// POST - Crear / Actualizar / Eliminar
// =======================
if ($method === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (!$data) {
        echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
        exit;
    }
    
    // Determinar acción
    $action = $data['_method'] ?? 'CREATE';
    
    try {
        // =======================
        // CREATE
        // =======================
        if ($action === 'CREATE') {
            $nombre = trim($data['nombre'] ?? '');
            $apellido = trim($data['apellido'] ?? '');
            $turno = $data['turno'] ?? 'AM';
            $seccion = trim($data['seccion'] ?? '');
            $color = $data['color'] ?? '#3498db';
            $telefono = trim($data['telefono'] ?? '');
            $email = trim($data['email'] ?? '');
            $usuario_id = !empty($data['usuario_id']) ? intval($data['usuario_id']) : null;
            $activo = isset($data['activo']) ? intval($data['activo']) : 1;
            
            if (empty($nombre)) {
                throw new Exception('El nombre es requerido');
            }
            
            $db->execute(
                "INSERT INTO camaristas 
                 (nombre, apellido, turno, seccion, color, telefono, email, usuario_id, activo, hotel_id, fecha_creacion, fecha_modificacion)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())",
                [$nombre, $apellido, $turno, $seccion, $color, $telefono, $email, $usuario_id, $activo]
            );
            
            echo json_encode([
                'success' => true,
                'message' => 'Camarista creado exitosamente'
            ]);
        }
        
        // =======================
        // UPDATE
        // =======================
        elseif ($action === 'PUT') {
            $id = intval($data['id'] ?? 0);
            
            if (!$id) {
                throw new Exception('ID requerido');
            }
            
            $nombre = trim($data['nombre'] ?? '');
            $apellido = trim($data['apellido'] ?? '');
            $turno = $data['turno'] ?? 'AM';
            $seccion = trim($data['seccion'] ?? '');
            $color = $data['color'] ?? '#3498db';
            $telefono = trim($data['telefono'] ?? '');
            $email = trim($data['email'] ?? '');
            $usuario_id = !empty($data['usuario_id']) ? intval($data['usuario_id']) : null;
            $activo = isset($data['activo']) ? intval($data['activo']) : 1;
            
            if (empty($nombre)) {
                throw new Exception('El nombre es requerido');
            }
            
            $db->execute(
                "UPDATE camaristas 
                 SET nombre = ?, 
                     apellido = ?,
                     turno = ?,
                     seccion = ?,
                     color = ?, 
                     telefono = ?, 
                     email = ?, 
                     usuario_id = ?, 
                     activo = ?,
                     fecha_modificacion = NOW()
                 WHERE id = ?",
                [$nombre, $apellido, $turno, $seccion, $color, $telefono, $email, $usuario_id, $activo, $id]
            );
            
            echo json_encode([
                'success' => true,
                'message' => 'Camarista actualizado exitosamente'
            ]);
        }
        
        // =======================
        // DELETE
        // =======================
        elseif ($action === 'DELETE') {
            $id = intval($data['id'] ?? 0);
            
            if (!$id) {
                throw new Exception('ID requerido');
            }
            
            // Soft delete (marcar como inactivo)
            $db->execute(
                "UPDATE camaristas SET activo = 0, fecha_modificacion = NOW() WHERE id = ?",
                [$id]
            );
            
            echo json_encode([
                'success' => true,
                'message' => 'Camarista desactivado exitosamente'
            ]);
        }
        
        else {
            throw new Exception('Acción no válida');
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
    
    exit;
}

// Método no permitido
http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Método no permitido']);