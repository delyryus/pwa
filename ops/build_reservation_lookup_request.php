<?php
/**
 * Genera el body XML para ReservationLookupRequest (HTNG)
 */

if (!function_exists('buildReservationLookupRequest')) {
function buildReservationLookupRequest(array $cfg, array $params = [])
{
    // Parámetros por defecto
    $resortId = isset($params['resort_id']) ? htmlspecialchars($params['resort_id'], ENT_XML1) : htmlspecialchars($cfg['hotel_code'] ?? 'VGORM', ENT_XML1);
    $reservationStatus = isset($params['reservation_status']) ? htmlspecialchars($params['reservation_status'], ENT_XML1) : 'CHECKED_IN';
    $roomNumber = isset($params['room_number']) ? htmlspecialchars($params['room_number'], ENT_XML1) : '';
    
    // Fechas por defecto (hoy)
    $today = gmdate("Y-m-d\T00:00:00");
    $startDate = isset($params['start_date']) ? $params['start_date'] : $today;
    $endDate = isset($params['end_date']) ? $params['end_date'] : $today;
    
    $body = '<ReservationLookupRequest xmlns="http://htng.org/PWS/2008B/SingleGuestItinerary/Reservation/Types" '
        . 'xmlns:a="http://htng.org/PWS/2008B/SingleGuestItinerary/Activity/Types" '
        . 'xmlns:c="http://htng.org/PWS/2008B/SingleGuestItinerary/Common/Types">'
        . '<ReservationLookupData reservationStatus="' . $reservationStatus . '">'
        . '<ResortId>' . $resortId . '</ResortId>';
    
    // Si se especifica un room number, agregarlo al filtro
    if (!empty($roomNumber)) {
        $body .= '<RoomNumber>' . $roomNumber . '</RoomNumber>';
    }
    
    $body .= '</ReservationLookupData>'
        . '</ReservationLookupRequest>';

    return $body;
}
}
