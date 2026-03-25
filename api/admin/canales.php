<?php
/**
 * API para gestion de canales OPERA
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
            $canales = $db->fetchAll(
                "SELECT c.*, h.nombre as hotel_nombre 
                 FROM canales_opera c 
                 INNER JOIN hoteles h ON c.hotel_id = h.id 
                 ORDER BY h.nombre, c.nombre_canal"
            );
            echo json_encode(array('success' => true, 'canales' => $canales));
            break;
            
        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            
            $id = isset($input['id']) ? intval($input['id']) : 0;
            $hotel_id = isset($input['hotel_id']) ? intval($input['hotel_id']) : 0;
            $nombre_canal = isset($input['nombre_canal']) ? trim($input['nombre_canal']) : 'OWS Principal';
            $endpoint = isset($input['endpoint']) ? trim($input['endpoint']) : '';
            $username = isset($input['username']) ? trim($input['username']) : '';
            $password = isset($input['password']) ? $input['password'] : '';
            $domain = isset($input['domain']) ? trim($input['domain']) : '';
            $chain_code = isset($input['chain_code']) ? strtoupper(trim($input['chain_code'])) : '';
            $hotel_code = isset($input['hotel_code']) ? strtoupper(trim($input['hotel_code'])) : '';
            $terminal_id = isset($input['terminal_id']) ? trim($input['terminal_id']) : 'CHAWEB';
            $entity_id = isset($input['entity_id']) ? trim($input['entity_id']) : null;
            $soap_timeout = isset($input['soap_timeout']) ? intval($input['soap_timeout']) : 30;
            $activo = isset($input['activo']) ? ($input['activo'] ? 1 : 0) : 1;
            $tipo_protocolo = isset($input['tipo_protocolo']) ? strtoupper(trim($input['tipo_protocolo'])) : 'OWS';
            $htng_namespace = isset($input['htng_namespace']) ? trim($input['htng_namespace']) : null;
            $htng_soap_action = isset($input['htng_soap_action']) ? trim($input['htng_soap_action']) : null;
            
            if ($hotel_id <= 0 || empty($endpoint) || empty($username) || empty($domain) || empty($chain_code) || empty($hotel_code)) {
                echo json_encode(array('success' => false, 'error' => 'Campos requeridos incompletos'));
                exit;
            }
            
            $data = array(
                'hotel_id' => $hotel_id,
                'nombre_canal' => $nombre_canal,
                'endpoint' => $endpoint,
                'tipo_protocolo' => $tipo_protocolo,
                'soap_action_base' => $tipo_protocolo === 'HTNG' ? ($htng_soap_action ?: 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl#') : 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl#',
                'username' => $username,
                'password' => $password,
                'domain' => $domain,
                'chain_code' => $chain_code,
                'hotel_code' => $hotel_code,
                'terminal_id' => $terminal_id,
                'system_type' => 'WEB',
                'destination_system' => 'PMS',
                'entity_id' => $entity_id,
                'soap_timeout' => $soap_timeout,
                'activo' => $activo
            );
            
            // Agregar campos HTNG si el protocolo es HTNG
            if ($tipo_protocolo === 'HTNG') {
                $data['htng_namespace'] = $htng_namespace;
                $data['htng_soap_action'] = $htng_soap_action;
            }
            
            if ($id > 0) {
                $db->update('canales_opera', $data, 'id = ?', array($id));
                echo json_encode(array('success' => true, 'message' => 'Canal actualizado', 'id' => $id));
            } else {
                $newId = $db->insert('canales_opera', $data);
                echo json_encode(array('success' => true, 'message' => 'Canal creado', 'id' => $newId));
            }
            break;
            
        case 'DELETE':
            $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
            if ($id <= 0) {
                echo json_encode(array('success' => false, 'error' => 'ID invalido'));
                exit;
            }
            $db->delete('canales_opera', 'id = ?', array($id));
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