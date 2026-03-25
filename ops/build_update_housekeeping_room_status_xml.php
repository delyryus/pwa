<?php
/**
 * build_update_housekeeping_room_status_xml.php
 * Genera el XML body para UpdateHouseKeepingRoomStatusRequest
 * Formato OPERA OWS 5.1 - Probado y funcionando
 */

if (!function_exists('buildUpdateHouseKeepingRoomStatusRequest')) {
/**
 * Construye el body XML para UpdateHouseKeepingRoomStatusRequest
 * 
 * @param array $cfg - Configuración OPERA (de getOperaConfig())
 * @param array $params - Parámetros:
 *   - RoomNumber (string|array): Número(s) de habitación
 *   - HKStatus (string): Estado HK (CL, DI, IP, PU, OO, OS) o nombre completo
 *   - FOStatus (string, opcional): Estado FO
 * @return string XML body
 */
function buildUpdateHouseKeepingRoomStatusRequest(array $cfg, array $params)
{
    $chain = htmlspecialchars($cfg['chain_code'] ?? '', ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'] ?? '', ENT_XML1);
    
    // Obtener habitación(es)
    $roomNumbers = isset($params['RoomNumber']) ? $params['RoomNumber'] : 
                   (isset($params['room_number']) ? $params['room_number'] : 
                   (isset($params['room']) ? $params['room'] : ''));
    
    if (!is_array($roomNumbers)) {
        $roomNumbers = array($roomNumbers);
    }
    
    // Obtener estado HK
    $hkStatus = isset($params['HKStatus']) ? $params['HKStatus'] : 
                (isset($params['hk_status']) ? $params['hk_status'] : 
                (isset($params['status']) ? $params['status'] : ''));
    
    // Mapear códigos cortos a nombres completos que espera OPERA
    $statusMap = array(
        'DI' => 'DIRTY',
        'CL' => 'CLEAN',
        'IP' => 'INSPECTED',
        'INS' => 'INSPECTED',
        'PU' => 'PICKUP',
        'OO' => 'OUT_OF_ORDER',
        'OOO' => 'OUT_OF_ORDER',
        'OS' => 'OUT_OF_SERVICE',
        'OOS' => 'OUT_OF_SERVICE',
        // Estados de disponibilidad (HouseKeepingStatus)
        'VAC' => 'VAC',
        'OCC' => 'OCC',
        'VACANT' => 'VAC',
        'OCCUPIED' => 'OCC',
        // También aceptar nombres completos
        'DIRTY' => 'DIRTY',
        'CLEAN' => 'CLEAN',
        'INSPECTED' => 'INSPECTED',
        'PICKUP' => 'PICKUP',
        'OUTOFORDER' => 'OUT_OF_ORDER',
        'OUT_OF_ORDER' => 'OUT_OF_ORDER',
        'OUTOFSERVICE' => 'OUT_OF_SERVICE',
        'OUT_OF_SERVICE' => 'OUT_OF_SERVICE'
    );
    
    $hkStatusNormalized = strtoupper(trim($hkStatus));
    $hkStatusFull = isset($statusMap[$hkStatusNormalized]) ? $statusMap[$hkStatusNormalized] : $hkStatusNormalized;
    
    // Construir XML
    $body = '<UpdateHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
    $body .= '<Criteria>';
    $body .= '<HouseKeepingStatus xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">';
    
    // Agregar cada habitación
    foreach ($roomNumbers as $roomNumber) {
        $roomNumber = trim($roomNumber);
        if ($roomNumber === '') continue;
        
        $body .= '<HouseKeepingStatus>';
        $body .= '<RoomNo>' . htmlspecialchars($roomNumber, ENT_XML1) . '</RoomNo>';
        $body .= '<RoomStatus>' . htmlspecialchars($hkStatusFull, ENT_XML1) . '</RoomStatus>';
        
        // HKStatus (HouseKeepingStatus) - convertir VAC/OCC a VACANT/OCCUPIED
        if (!empty($params['HKStatusValue']) || !empty($params['hk_status_value'])) {
            $hkStatusVal = !empty($params['HKStatusValue']) ? $params['HKStatusValue'] : $params['hk_status_value'];
            $hkStatusVal = strtoupper(trim($hkStatusVal));
            
            // Convertir códigos cortos a valores OPERA
            if ($hkStatusVal === 'VAC') $hkStatusVal = 'VACANT';
            if ($hkStatusVal === 'OCC') $hkStatusVal = 'OCCUPIED';
            
            $body .= '<HKStatus>' . htmlspecialchars($hkStatusVal, ENT_XML1) . '</HKStatus>';
        }
        
        $body .= '</HouseKeepingStatus>';
    }
    
    $body .= '</HouseKeepingStatus>';
    $body .= '</Criteria>';
    $body .= '</UpdateHouseKeepingRoomStatusRequest>';
    
    return $body;
}
}

if (!function_exists('isValidHKStatus')) {
/**
 * Valida si un estado HK es válido
 */
function isValidHKStatus($status)
{
    $validStatuses = array(
        'DI', 'DIRTY',
        'CL', 'CLEAN',
        'IP', 'INS', 'INSPECTED',
        'PU', 'PICKUP',
        'OO', 'OOO', 'OUTOFORDER', 'OUT_OF_ORDER',
        'OS', 'OOS', 'OUTOFSERVICE', 'OUT_OF_SERVICE',
        // Estados de disponibilidad (HouseKeepingStatus)
        'VAC', 'OCC', 'VACANT', 'OCCUPIED'
    );
    
    return in_array(strtoupper(trim($status)), $validStatuses);
}
}

if (!function_exists('getHKStatusDescription')) {
/**
 * Obtiene descripción legible del estado HK
 */
function getHKStatusDescription($status)
{
    $descriptions = array(
        'DI' => 'Sucia',
        'DIRTY' => 'Sucia',
        'CL' => 'Limpia',
        'CLEAN' => 'Limpia',
        'IP' => 'Inspeccionada',
        'INS' => 'Inspeccionada',
        'INSPECTED' => 'Inspeccionada',
        'PU' => 'En Progreso',
        'PICKUP' => 'En Progreso',
        'OO' => 'Fuera de Orden',
        'OOO' => 'Fuera de Orden',
        'OUTOFORDER' => 'Fuera de Orden',
        'OUT_OF_ORDER' => 'Fuera de Orden',
        'OS' => 'Fuera de Servicio',
        'OOS' => 'Fuera de Servicio',
        'OUTOFSERVICE' => 'Fuera de Servicio',
        'OUT_OF_SERVICE' => 'Fuera de Servicio',
        'VAC' => 'Disponible',
        'VACANT' => 'Disponible',
        'OCC' => 'Ocupada',
        'OCCUPIED' => 'Ocupada'
    );
    
    $key = strtoupper(trim($status));
    return isset($descriptions[$key]) ? $descriptions[$key] : $status;
}
}