<?php
/**
 * API para codigos de mantenimiento (CRUD completo)
 * Ruta esperada: /api/admin/codigos_mant.php
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();


if (!$auth->isAuthenticated() || (!$auth->isAdmin() && !$auth->isSupervisor())) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Sin permisos']);
    exit;
}

// Permitir GET para supervisores, resto solo admin
if ($auth->isSupervisor() && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Sin permisos']);
    exit;
}

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

// ----------------------------
// OVERRIDE de método para IIS-friendly (POST + _method=PUT/DELETE)
// ----------------------------
if ($method === 'POST' && isset($_POST['_method'])) {
    $override = strtoupper(trim($_POST['_method']));
    if ($override === 'DELETE') $method = 'DELETE';
    if ($override === 'PUT') $method = 'PUT';
}

try {
    switch ($method) {

        // --------------------------------------------------
        // GET – LISTAR CÓDIGOS
        // --------------------------------------------------
        case 'GET':
            $codigos = $db->fetchAll(
                "SELECT c.* 
                 FROM codigos_mantenimiento c
                 ORDER BY c.codigo"
            );
            echo json_encode(['success' => true, 'codigos' => $codigos]);
            break;

        // --------------------------------------------------
        // POST – CREAR CÓDIGO (acepta JSON o form-data)
        // --------------------------------------------------
        case 'POST':
            // Intentamos JSON body, si no existe usamos $_POST
            $raw = file_get_contents('php://input');
            $input = json_decode($raw, true);
            if (!is_array($input)) $input = $_POST;

            $codigo       = strtoupper(trim($input['codigo'] ?? ''));
            $descripcion  = trim($input['descripcion'] ?? '');
            $categoria    = trim($input['categoria'] ?? ($input['category'] ?? 'general'));
			$tiempo		  = trim($input['tiempo_estimado'] ?? '');	
            //$hotel_id     = isset($input['hotel_id']) && $input['hotel_id'] !== '' ? intval($input['hotel_id']) : null;
            $activo       = isset($input['activo']) ? intval($input['activo']) : 1;

            if (!$codigo || !$descripcion) {
                echo json_encode(['success' => false, 'error' => 'Código y descripción son obligatorios']);
                exit;
            }

            $newId = $db->insert('codigos_mantenimiento', [
                'codigo' => $codigo,
                'descripcion' => $descripcion,
                'categoria' => $categoria ?: 'general',
				'tiempo_estimado' => $tiempo,
                //'hotel_id' => $hotel_id,
                'activo' => $activo,
                'created_at' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['success' => true, 'id' => $newId]);
            break;

        // --------------------------------------------------
        // PUT – EDITAR CÓDIGO (IIS: enviar POST con _method=PUT y form-urlencoded)
        // --------------------------------------------------
        case 'PUT':
            // Try JSON body first, if none use $_POST (override scenario)
            $raw = file_get_contents('php://input');
            $input = json_decode($raw, true);
            if (!is_array($input)) $input = $_POST;

            $id = intval($input['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                exit;
            }

            $codigo      = strtoupper(trim($input['codigo'] ?? ''));
            $descripcion = trim($input['descripcion'] ?? '');
            $categoria   = trim($input['categoria'] ?? 'general');
           // $hotel_id    = isset($input['hotel_id']) && $input['hotel_id'] !== '' ? intval($input['hotel_id']) : null;
            $activo      = isset($input['activo']) ? intval($input['activo']) : 1;
			$tiempo		 = trim($input['tiempo_estimado'] ?? '');
            // Validación básica (puedes ampliar)
            if (!$codigo || !$descripcion) {
                echo json_encode(['success' => false, 'error' => 'Código y descripción son obligatorios']);
                exit;
            }

            $db->update('codigos_mantenimiento', [
                'codigo' => $codigo,
                'descripcion' => $descripcion,
                'categoria' => $categoria ?: 'general',
               // 'hotel_id' => $hotel_id,
			   'tiempo_estimado' => $tiempo,
                'activo' => $activo,
            ], 'id = ?', [$id]);

            echo json_encode(['success' => true]);
            break;

        // --------------------------------------------------
        // DELETE – ELIMINAR CÓDIGO (IIS: enviar POST con _method=DELETE y form-urlencoded id=)
        // --------------------------------------------------
        case 'DELETE':
            // In override scenario id comes from $_POST
            $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                exit;
            }

            $db->delete('codigos_mantenimiento', 'id = ?', [$id]);
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Método no permitido']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
