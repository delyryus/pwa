<?php
/**
 * Genera el body XML para FetchHouseKeepingRoomStatusRequest
 * Parámetros opcionales en $params (dejar vacío para traer todo)
 */

if (!function_exists('buildFetchHouseKeepingRoomStatusRequest')) {
function buildFetchHouseKeepingRoomStatusRequest(array $cfg, array $params = [])
{
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);

    // Determinar protocolo y namespaces
    $protocolType = isset($cfg['tipo_protocolo']) ? strtoupper(trim($cfg['tipo_protocolo'])) : 'OWS';
    
    if ($protocolType === 'HTNG') {
        $mainNamespace = !empty($cfg['htng_namespace']) ? $cfg['htng_namespace'] : 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl';
        $ogNamespace = 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl';
        $commonNamespace = 'http://webservices.micros.com/htng/5.1/Common/';
    } else {
        // OWS por defecto
        $mainNamespace = 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl';
        $ogNamespace = 'http://webservices.micros.com/og/4.3/HouseKeeping/';
        $commonNamespace = 'http://webservices.micros.com/og/4.3/Common/';
    }

    // Si no se pasan criterios, dejamos <Criteria/> para pedir "todas"
    $criteria = '';

    // Lista helper - usa namespaces según protocolo
    $mklist = function($name, $values, $ns) {
        if (empty($values) || !is_array($values)) return '';
        $out = "<{$name} xmlns=\"{$ns}\">";
        foreach ($values as $v) {
            $out .= "<Code xmlns=\"" . $ns . "\">" . htmlspecialchars($v, ENT_XML1) . "</Code>";
        }
        $out .= "</{$name}>";
        return $out;
    };

    if (!empty($params['FromRoom'])) $criteria .= '<FromRoom xmlns="' . $ogNamespace . '">' . htmlspecialchars($params['FromRoom'], ENT_XML1) . '</FromRoom>';
    if (!empty($params['ToRoom'])) $criteria .= '<ToRoom xmlns="' . $ogNamespace . '">' . htmlspecialchars($params['ToRoom'], ENT_XML1) . '</ToRoom>';

    $criteria .= $mklist('RoomNumberList', $params['RoomNumberList'] ?? [], $ogNamespace);
    $criteria .= $mklist('RoomClassList', $params['RoomClassList'] ?? [], $ogNamespace);
    $criteria .= $mklist('RoomTypeList', $params['RoomTypeList'] ?? [], $ogNamespace);
    $criteria .= $mklist('RoomFloorList', $params['RoomFloorList'] ?? [], $ogNamespace);
    $criteria .= $mklist('HKSectionList', $params['HKSectionList'] ?? [], $ogNamespace);
    $criteria .= $mklist('RoomStatusList', $params['RoomStatusList'] ?? [], $ogNamespace);
    $criteria .= $mklist('HKStatusList', $params['HKStatusList'] ?? [], $ogNamespace);
    $criteria .= $mklist('FOStatusList', $params['FOStatusList'] ?? [], $ogNamespace);
    $criteria .= $mklist('ReservationStatusList', $params['ReservationStatusList'] ?? [], $ogNamespace);

    $criteriaXml = $criteria === '' ? '<Criteria/>' : '<Criteria>' . $criteria . '</Criteria>';

    $body = '<FetchHouseKeepingRoomStatusRequest xmlns="' . $mainNamespace . '">';
    $body .= "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />";
    $body .= $criteriaXml;
    $body .= '</FetchHouseKeepingRoomStatusRequest>';

    return $body;
}
}
