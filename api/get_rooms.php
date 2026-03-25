<?php
/**
 * api/get_rooms.php - Obtener lista de habitaciones desde OPERA
 * Devuelve JSON con números de habitación
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Config.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

// Función para fetch OPERA
function safe_fetch_api($url) {
    $ctx = stream_context_create(array('http' => array('timeout' => 5)));
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp !== false) return $resp;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        $out = curl_exec($ch);
        // curl_close() es deprecado en PHP 8.5+
        return $out;
    }
    return false;
}

function parse_hk_xml_to_rooms($xmlString) {
    $rooms = array();
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xmlString)) return $rooms;
    $xp = new DOMXPath($dom);
    $nodes = $xp->query("//*[local-name()='HKRoomStatus' or local-name()='HouseKeepingRoomStatus' or local-name()='HKRoom']");
    foreach ($nodes as $node) {
        if (!($node instanceof DOMElement)) continue;
        $get = function($names) use ($xp, $node) {
            foreach ((array)$names as $n) {
                if ($node->hasAttribute($n)) {
                    $v = trim($node->getAttribute($n));
                    if ($v !== '') return $v;
                }
                $val = $xp->evaluate("string(.//*[local-name()='{$n}'][1])", $node);
                if ($val !== null && trim($val) !== '') return trim($val);
            }
            return '';
        };
        $roomNumber = $get(array('RoomNumber','Room','Number','Code'));
        if ($roomNumber === '') continue;
        $rooms[] = array(
            'roomNumber' => $roomNumber,
            'roomStatus' => strtoupper($get(array('RoomStatus','roomStatus','RoomStatusCode'))),
        );
    }
    return $rooms;
}

// Función para mapear códigos de estado OPERA a nombres legibles
function mapearEstadoOPERA($codigo) {
    $codigo = strtoupper(trim($codigo));
    $mapa = [
        'VC' => 'Vacante Limpia',
        'VD' => 'Vacante Sucia',
        'OC' => 'Ocupada',
        'OD' => 'Ocupada Sucia',
        'CL' => 'Limpia',
        'DI' => 'Sucia',
        'IP' => 'Inspeccionada',
        'PU' => 'Limpieza',
        'OOO' => 'Fuera Servicio',
        'VA' => 'Vacante'
    ];
    
    return isset($mapa[$codigo]) ? $mapa[$codigo] : $codigo;
}

try {
    $raw = null;

    // Intentar obtener datos desde el script interno
    try {
        $rawJson = include __DIR__ . '/fetch_data_internal.php';
        if ($rawJson && is_string($rawJson)) {
            $raw = $rawJson;
        }
    } catch (Exception $e) {
        $raw = null;
    }

    // Si falla, intentar con HTTP
    if (!$raw) {
        $apiUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/api/fetch_data.php';
        $raw = safe_fetch_api($apiUrl);
    }

    $rooms = array();
    
    if ($raw) {
        $maybeJson = @json_decode($raw, true);
        if (is_array($maybeJson)) {
            if (isset($maybeJson['rooms']) && is_array($maybeJson['rooms'])) {
                $rooms = $maybeJson['rooms'];
            } elseif (isset($maybeJson[0])) {
                $rooms = $maybeJson;
            } else {
                $rooms = parse_hk_xml_to_rooms($raw);
            }
        } else {
            $rooms = parse_hk_xml_to_rooms($raw);
        }
    }

    // Extraer solo los números de habitación y ordenar (mantener info completa)
    $roomNumbers = array();
    if (is_array($rooms)) {
        foreach ($rooms as $room) {
            if (isset($room['roomNumber']) && !empty($room['roomNumber'])) {
                $status = isset($room['roomStatus']) ? $room['roomStatus'] : 'UNKNOWN';
                $statusDisplay = mapearEstadoOPERA($status);
                
                $roomNumbers[] = array(
                    'roomNumber' => $room['roomNumber'],
                    'roomStatus' => $statusDisplay,
                    'roomStatusCode' => $status
                );
            }
        }
    }
    
    // Ordenar numéricamente
    usort($roomNumbers, function($a, $b) {
        $numA = intval($a['roomNumber']);
        $numB = intval($b['roomNumber']);
        return $numA <=> $numB;
    });

    echo json_encode([
        'success' => true,
        'rooms' => $roomNumbers,
        'count' => count($roomNumbers)
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
