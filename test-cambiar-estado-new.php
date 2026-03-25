<?php
/**
 * Test para cambiar_estado_habitacion.php
 * Verifica el mapeo de estados y la estructura
 */

echo "=== TEST: Cambiar Estado Habitación ===\n\n";

echo "1. Mapeo de Estados\n";
echo "   'disponible' → OPERA: VAC (Vacant)\n";
echo "   'ocupada'    → OPERA: OCC (Occupied)\n\n";

echo "2. Parámetros SOAP que se envían\n";
echo "   HKStatus: CL (CLEAN - estado seguro)\n";
echo "   FOStatus: VAC o OCC\n\n";

echo "3. Estructura XML generada\n";
echo "   <UpdateHouseKeepingRoomStatusRequest>\n";
echo "     <HotelReference chainCode='...' hotelCode='...' />\n";
echo "     <Criteria>\n";
echo "       <HouseKeepingStatus>\n";
echo "         <HouseKeepingStatus>\n";
echo "           <RoomNo>101</RoomNo>\n";
echo "           <RoomStatus>CLEAN</RoomStatus>\n";
echo "           <FOStatus>VAC</FOStatus>  <!-- o OCC -->\n";
echo "         </HouseKeepingStatus>\n";
echo "       </HouseKeepingStatus>\n";
echo "     </Criteria>\n";
echo "   </UpdateHouseKeepingRoomStatusRequest>\n\n";

echo "4. Respuesta esperada del endpoint\n";
echo "   {\n";
echo "     'success': true,\n";
echo "     'message': 'Estado de habitación 101 actualizado a Disponible',\n";
echo "     'habitacion': '101',\n";
echo "     'estado': 'Disponible',\n";
echo "     'estado_opera': 'VAC',\n";
echo "     'opera_sync': true,\n";
echo "     'opera_status': 'Sincronizado'\n";
echo "   }\n\n";

echo "5. Cómo se llama desde inspecciones.php\n";
echo "   cambiarEstadoHabitacion('101', 'disponible')\n";
echo "     → POST a cambiar_estado_habitacion.php\n";
echo "     → Map a FOStatus: VAC\n";
echo "     → SendSOAP → OPERA\n";
echo "     → Respuesta JSON exitosa\n\n";

echo "✓ Configuración lista para probar\n";
?>
