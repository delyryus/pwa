<?php
/**
 * API para gestión de problemas de calidad
 * Maneja CRUD de problemas mostrados en inspecciones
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

if (!$auth->isAdmin() && !$auth->isSupervisor()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Sin permisos'));
    exit;
}

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

// Override de método para IIS-friendly (POST + _method=DELETE)
if ($method === 'POST' && isset($_POST['_method'])) {
    $override = strtoupper(trim($_POST['_method']));
    if ($override === 'DELETE') $method = 'DELETE';
}

try {
    switch ($method) {
        case 'GET':
            // Listar problemas de calidad
            $problemas = $db->fetchAll(
                "SELECT * FROM problemas_calidad ORDER BY categoria, codigo"
            );
            
            echo json_encode(array('success' => true, 'problemas' => $problemas));
            break;
            
        case 'POST':
            // Crear o actualizar problema
            $input = json_decode(file_get_contents('php://input'), true);
            
            $id = isset($input['id']) ? intval($input['id']) : 0;
            $codigo = isset($input['codigo']) ? trim($input['codigo']) : '';
            $descripcion = isset($input['descripcion']) ? trim($input['descripcion']) : '';
            $categoria = isset($input['categoria']) ? trim($input['categoria']) : '';
            $severidad = isset($input['severidad']) ? trim($input['severidad']) : 'media';
            $activo = isset($input['activo']) ? ($input['activo'] ? 1 : 0) : 1;
            
            // Validaciones
            if (empty($codigo) || empty($descripcion) || empty($categoria)) {
                echo json_encode(array('success' => false, 'error' => 'Campos requeridos incompletos'));
                exit;
            }
            
            // Validar severidad
            $severidadesValidas = array('baja', 'media', 'alta', 'critica');
            if (!in_array($severidad, $severidadesValidas)) {
                echo json_encode(array('success' => false, 'error' => 'Severidad no válida'));
                exit;
            }
            
            // Verificar código único
            $existing = $db->fetchOne(
                "SELECT id FROM problemas_calidad WHERE codigo = ? AND id != ?",
                array($codigo, $id)
            );
            
            if ($existing) {
                echo json_encode(array('success' => false, 'error' => 'El código ya existe'));
                exit;
            }
            
            if ($id > 0) {
                // ========================================
                // ACTUALIZAR PROBLEMA EXISTENTE
                // ========================================
                $data = array(
                    'codigo' => $codigo,
                    'descripcion' => $descripcion,
                    'categoria' => $categoria,
                    'severidad' => $severidad,
                    'activo' => $activo
                );
                
                $result = $db->update(
                    'problemas_calidad',
                    $data,
                    'id = ?',
                    array($id)
                );
                
                if ($result) {
                    echo json_encode(array(
                        'success' => true,
                        'message' => 'Problema actualizado correctamente',
                        'id' => $id
                    ));
                } else {
                    echo json_encode(array('success' => false, 'error' => 'Error al actualizar'));
                }
            } else {
                // ========================================
                // CREAR NUEVO PROBLEMA
                // ========================================
                $data = array(
                    'codigo' => $codigo,
                    'descripcion' => $descripcion,
                    'categoria' => $categoria,
                    'severidad' => $severidad,
                    'activo' => $activo,
                    'created_at' => date('Y-m-d H:i:s')
                );
                
                $lastId = $db->insert('problemas_calidad', $data);
                
                if ($lastId) {
                    echo json_encode(array(
                        'success' => true,
                        'message' => 'Problema creado correctamente',
                        'id' => $lastId
                    ));
                } else {
                    echo json_encode(array('success' => false, 'error' => 'Error al crear'));
                }
            }
            break;
            
        case 'DELETE':
            // Eliminar problema
            $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
            
            if ($id <= 0) {
                echo json_encode(array('success' => false, 'error' => 'ID no válido'));
                exit;
            }
            
            // Verificar que el problema existe
            $problema = $db->fetchOne("SELECT id FROM problemas_calidad WHERE id = ?", array($id));
            if (!$problema) {
                echo json_encode(array('success' => false, 'error' => 'Problema no encontrado'));
                exit;
            }
            
            // Eliminar
            $result = $db->delete('problemas_calidad', 'id = ?', array($id));
            
            if ($result) {
                echo json_encode(array('success' => true, 'message' => 'Problema eliminado correctamente'));
            } else {
                echo json_encode(array('success' => false, 'error' => 'Error al eliminar'));
            }
            break;
            
        default:
            http_response_code(405);
            echo json_encode(array('success' => false, 'error' => 'Método no permitido'));
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => 'Error del servidor: ' . $e->getMessage()));
}
