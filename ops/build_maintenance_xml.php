<?php
/**
 * Builders XML para operaciones de Mantenimiento
 * Compatible con PHP 5.6+
 * 
 * Operaciones soportadas:
 * - FetchRoomMaintenance
 * - CreateRoomMaintenance
 * - ResolveRoomMaintenance
 * - UnResolveRoomMaintenance
 * - DeleteRoomMaintenance
 */

/**
 * Genera XML para FetchRoomMaintenanceRequest
 * 
 * @param array $cfg - Configuración del sistema
 * @param array $params - Parámetros opcionales:
 *   - RoomNumber: Filtrar por habitación
 *   - MaintenanceCode: Filtrar por código de mantenimiento
 *   - MaintenanceStatus: ALL, RESOLVED, UNRESOLVED (default: ALL)
 *   - MaintenanceId: ID específico de mantenimiento
 */
if (!function_exists('buildFetchRoomMaintenanceRequest')) {
function buildFetchRoomMaintenanceRequest(array $cfg, array $params = array())
{
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    
    $criteria = '';
    
    // MaintenanceId opcional
    if (!empty($params['MaintenanceId'])) {
        $criteria .= '<MaintenanceId type="INTERNAL" xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' 
                   . htmlspecialchars($params['MaintenanceId'], ENT_XML1) 
                   . '</MaintenanceId>';
    }
    
    // MaintenanceCode opcional
    if (!empty($params['MaintenanceCode'])) {
        $criteria .= '<MaintenanceCode xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' 
                   . htmlspecialchars($params['MaintenanceCode'], ENT_XML1) 
                   . '</MaintenanceCode>';
    }
    
    // RoomNumber opcional
    if (!empty($params['RoomNumber'])) {
        $criteria .= '<RoomNumber xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' 
                   . htmlspecialchars($params['RoomNumber'], ENT_XML1) 
                   . '</RoomNumber>';
    }
    
    // MaintenanceStatus (default: ALL)
    $status = isset($params['MaintenanceStatus']) ? strtoupper($params['MaintenanceStatus']) : 'ALL';
    if (!in_array($status, array('ALL', 'RESOLVED', 'UNRESOLVED'))) {
        $status = 'ALL';
    }
    $criteria .= '<MaintenanceStatus xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' . $status . '</MaintenanceStatus>';
    
    $body = '<FetchRoomMaintenanceRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
    $body .= '<Criteria>' . $criteria . '</Criteria>';
    $body .= '</FetchRoomMaintenanceRequest>';
    
    return $body;
}
}

/**
 * Genera XML para CreateRoomMaintenanceRequest
 * 
 * @param array $cfg - Configuración del sistema
 * @param array $params - Parámetros:
 *   - RoomNumber (requerido): Número de habitación
 *   - MaintenanceCode (requerido): Código del tipo de mantenimiento
 *   - Remarks: Descripción/comentarios
 *   - AssignedToUser: Usuario asignado
 *   - ExpectedByDate: Fecha esperada de resolución (formato Y-m-d o Y-m-d\TH:i:s)
 */
if (!function_exists('buildCreateRoomMaintenanceRequest')) {
function buildCreateRoomMaintenanceRequest(array $cfg, array $params = array())
{
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    
    // Validar parámetros requeridos
    if (empty($params['RoomNumber'])) {
        throw new InvalidArgumentException('RoomNumber es requerido');
    }
    if (empty($params['MaintenanceCode'])) {
        throw new InvalidArgumentException('MaintenanceCode es requerido');
    }
    
    $roomNumber = htmlspecialchars($params['RoomNumber'], ENT_XML1);
    $maintenanceCode = htmlspecialchars($params['MaintenanceCode'], ENT_XML1);
    $remarks = isset($params['Remarks']) ? htmlspecialchars($params['Remarks'], ENT_XML1) : '';
    
    // Construir Maintenance
    $maintenanceXml = '<Maintenance xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">';
    $maintenanceXml .= '<MaintenanceCode>' . $maintenanceCode . '</MaintenanceCode>';
    if ($remarks !== '') {
        $maintenanceXml .= '<Remarks>' . $remarks . '</Remarks>';
    }
    $maintenanceXml .= '</Maintenance>';
    
    // RoomNumber
    $roomXml = '<RoomNumber xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' . $roomNumber . '</RoomNumber>';
    
    // AssignedUserInfo opcional
    $assignedXml = '';
    if (!empty($params['AssignedToUser']) || !empty($params['ExpectedByDate'])) {
        $assignedXml = '<AssignedUserInfo xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">';
        
        if (!empty($params['AssignedToUser'])) {
            $assignedXml .= '<AssignedToUserName>' . htmlspecialchars($params['AssignedToUser'], ENT_XML1) . '</AssignedToUserName>';
        }
        
        if (!empty($params['ExpectedByDate'])) {
            // Formatear fecha
            $date = $params['ExpectedByDate'];
            if (strpos($date, 'T') === false) {
                $date .= 'T23:59:59';
            }
            $assignedXml .= '<ExpectedByDate>' . htmlspecialchars($date, ENT_XML1) . '</ExpectedByDate>';
        }
        
        $assignedXml .= '</AssignedUserInfo>';
    }
    
    $body = '<CreateRoomMaintenanceRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
    $body .= '<Criteria>';
    $body .= $maintenanceXml;
    $body .= $roomXml;
    $body .= $assignedXml;
    $body .= '</Criteria>';
    $body .= '</CreateRoomMaintenanceRequest>';
    
    return $body;
}
}

/**
 * Genera XML para ResolveRoomMaintenanceRequest
 * 
 * @param array $cfg - Configuración del sistema
 * @param array $params - Parámetros:
 *   - MaintenanceId (requerido): ID del ticket de mantenimiento
 *   - ResolvedBy: Usuario que resuelve
 *   - Remarks: Comentarios de resolución
 */
if (!function_exists('buildResolveRoomMaintenanceRequest')) {
function buildResolveRoomMaintenanceRequest(array $cfg, array $params = array())
{
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    
    if (empty($params['MaintenanceId'])) {
        throw new InvalidArgumentException('MaintenanceId es requerido');
    }
    
    $maintenanceId = htmlspecialchars($params['MaintenanceId'], ENT_XML1);
    
    $criteria = '<MaintenanceId type="INTERNAL" xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' 
              . $maintenanceId . '</MaintenanceId>';
    
    if (!empty($params['ResolvedBy'])) {
        $criteria .= '<ResolvedByUserName xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' 
                   . htmlspecialchars($params['ResolvedBy'], ENT_XML1) 
                   . '</ResolvedByUserName>';
    }
    
    if (!empty($params['Remarks'])) {
        $criteria .= '<Remarks xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">' 
                   . htmlspecialchars($params['Remarks'], ENT_XML1) 
                   . '</Remarks>';
    }
    
    $body = '<ResolveRoomMaintenanceRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
    $body .= '<Criteria>' . $criteria . '</Criteria>';
    $body .= '</ResolveRoomMaintenanceRequest>';
    
    return $body;
}
}

/**
 * Genera XML para UnResolveRoomMaintenanceRequest
 */
if (!function_exists('buildUnResolveRoomMaintenanceRequest')) {
function buildUnResolveRoomMaintenanceRequest(array $cfg, array $params = array())
{
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    
    if (empty($params['MaintenanceId'])) {
        throw new InvalidArgumentException('MaintenanceId es requerido');
    }
    
    $maintenanceId = htmlspecialchars($params['MaintenanceId'], ENT_XML1);
    
    // Probar sin type attribute
    $body = '<UnResolveRoomMaintenanceRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
    $body .= '<MaintenanceId xmlns="http://webservices.micros.com/og/4.3/Common/" type="INTERNAL">' . $maintenanceId . '</MaintenanceId>';
    $body .= '</UnResolveRoomMaintenanceRequest>';
    
    return $body;
}
}

/**
 * Genera XML para DeleteRoomMaintenanceRequest
 */
if (!function_exists('buildDeleteRoomMaintenanceRequest')) {
function buildDeleteRoomMaintenanceRequest(array $cfg, array $params = array())
{
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    
    if (empty($params['MaintenanceId'])) {
        throw new InvalidArgumentException('MaintenanceId es requerido');
    }
    
    $maintenanceId = htmlspecialchars($params['MaintenanceId'], ENT_XML1);
    
    // MaintenanceId usa namespace Common (s2:UniqueID)
    $body = '<DeleteRoomMaintenanceRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
    $body .= '<MaintenanceId type="INTERNAL" xmlns="http://webservices.micros.com/og/4.3/Common/">' . $maintenanceId . '</MaintenanceId>';
    $body .= '</DeleteRoomMaintenanceRequest>';
    
    return $body;
}
}

/**
 * Lista de códigos de mantenimiento comunes
 * Ajustar según la configuración de OPERA del hotel
 */
if (!function_exists('getMaintenanceCodes')) {
function getMaintenanceCodes()
{
    return array(
        'PLUMBING' => 'Plomer&iacute;a',
        'ELECTRIC' => 'El&eacute;ctrico',
        'AC' => 'Aire Acondicionado',
        'TV' => 'Televisi&oacute;n',
        'PHONE' => 'Tel&eacute;fono',
        'FURNITURE' => 'Mobiliario',
        'DOOR' => 'Puerta/Cerradura',
        'WINDOW' => 'Ventana',
        'BATHROOM' => 'Ba&ntilde;o',
        'CARPET' => 'Alfombra/Piso',
        'PAINT' => 'Pintura',
        'OTHER' => 'Otro'
    );
}
}