<?php
/**
 * API para gestion de hoteles
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Sin permisos'));
    exit;
}

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            $hoteles = $db->fetchAll("SELECT * FROM hoteles ORDER BY nombre");
            echo json_encode(array('success' => true, 'hoteles' => $hoteles));
            break;
            
        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            
            $id = isset($input['id']) ? intval($input['id']) : 0;
            $codigo = isset($input['codigo']) ? strtoupper(trim($input['codigo'])) : '';
            $nombre = isset($input['nombre']) ? trim($input['nombre']) : '';
            $direccion = isset($input['direccion']) ? trim($input['direccion']) : null;
            $telefono = isset($input['telefono']) ? trim($input['telefono']) : null;
            $email = isset($input['email']) ? trim($input['email']) : null;
            $activo = isset($input['activo']) ? ($input['activo'] ? 1 : 0) : 1;
            
            if (empty($codigo) || empty($nombre)) {
                echo json_encode(array('success' => false, 'error' => 'Codigo y nombre son requeridos'));
                exit;
            }
            
            // Verificar codigo unico
            $existing = $db->fetchOne("SELECT id FROM hoteles WHERE codigo = ? AND id != ?", array($codigo, $id));
            if ($existing) {
                echo json_encode(array('success' => false, 'error' => 'El codigo ya existe'));
                exit;
            }
            
            $data = array(
                'codigo' => $codigo,
                'nombre' => $nombre,
                'direccion' => $direccion,
                'telefono' => $telefono,
                'email' => $email,
                'activo' => $activo
            );
            
            if ($id > 0) {
                $db->update('hoteles', $data, 'id = ?', array($id));
                echo json_encode(array('success' => true, 'message' => 'Hotel actualizado', 'id' => $id));
            } else {
                $newId = $db->insert('hoteles', $data);
                echo json_encode(array('success' => true, 'message' => 'Hotel creado', 'id' => $newId));
            }
            break;
            
        case 'DELETE':
            $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
            if ($id <= 0) {
                echo json_encode(array('success' => false, 'error' => 'ID invalido'));
                exit;
            }
            $db->delete('hoteles', 'id = ?', array($id));
            echo json_encode(array('success' => true));
            break;
            
        default:
            http_response_code(405);
            echo json_encode(array('success' => false, 'error' => 'Metodo no permitido'));
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => $e->getMessage()));
}