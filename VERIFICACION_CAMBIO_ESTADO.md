# Verificación: Cambio de Estado de Habitaciones (HouseKeepingStatus)

## Resumen de cambios
- ✅ Endpoint: `/api/cambiar_estado_habitacion.php` ahora envía XML correcto a OPERA
- ✅ Estructura XML:
  - `RoomStatus` = CLEAN (estado de limpieza, no cambia)
  - `FOStatus` = VACANT (disponible) o OCCUPIED (ocupada)
- ✅ Logs detallados guardados en `/logs/cambiar_estado_*.xml y .log`

## Cómo verificar que funciona

### Opción 1: Test manual (recomendado)
Acceder a: http://localhost/test-cambiar-estado-manual.php?habitacion=101&estado=disponible

Debería ver:
```json
{
  "success": true/false,
  "habitacion": "101",
  "estado": "disponible",
  "hk_status": "VAC",
  "opera_response_code": 200,
  "logs": {
    "request": "/logs/manual_test_request.xml",
    "response": "/logs/manual_test_response.xml"
  }
}
```

### Opción 2: Desde inspecciones
1. Abre inspecciones.php
2. Crea una nueva inspección
3. Selecciona habitación
4. Selecciona estado: "Vacante" o "Ocupada"
5. Guarda la inspección
6. Abre consola (F12) → Network
7. Busca POST a `cambiar_estado_habitacion.php`
8. Revisa la respuesta JSON

### Verificar en los logs
Los archivos de debug se guardan en: `c:\inetpub\hk-clients\viaggio\logs\`

**Archivos generados:**
- `cambiar_estado_request.xml` - XML enviado a OPERA
- `cambiar_estado_response.xml` - Respuesta de OPERA
- `cambiar_estado_debug.log` - Log detallado (timestamp, room, estado, HTTP code, error)

### Verificar en OPERA
1. Accede a Front Office de OPERA
2. Busca la habitación (ej: 101)
3. Verifica si `FOStatus` cambió a VACANT u OCCUPIED
4. Verifica en el query XML si el campo `<FOStatus>` está presente

## XML que se envía

Ejemplo para habitación 101 → Disponible:
```xml
<?xml version="1.0"?>
<UpdateHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">
  <HotelReference chainCode="CHAIN" hotelCode="HOTEL"/>
  <Criteria>
    <HouseKeepingStatus xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">
      <HouseKeepingStatus>
        <RoomNo>101</RoomNo>
        <RoomStatus>CLEAN</RoomStatus>
        <FOStatus>VACANT</FOStatus>
      </HouseKeepingStatus>
    </HouseKeepingStatus>
  </Criteria>
</UpdateHouseKeepingRoomStatusRequest>
```

## Troubleshooting

### Si el JSON devuelve error
- Revisa `/logs/cambiar_estado_debug.log` para causa exacta
- Verifica que OPERA esté accesible (ping al endpoint)
- Comprueba las credenciales en config

### Si no hay logs
- Verifica que `/logs/` tiene permisos de escritura
- Revisa que `ob_get_clean()` se ejecute correctamente

### Si changed pero no aparece en consulta
- El cambio se realizó pero la consulta puede tomar tiempo para actualizar
- Intenta refrescar los datos en OPERA
- Revisa el `FOStatus` directamente en base de datos OPERA

## Archivos modificados
1. `/api/cambiar_estado_habitacion.php` - Endpoint principal con logging
2. `/ops/build_update_housekeeping_room_status_xml.php` - Convierte VAC→VACANT, OCC→OCCUPIED
3. `/inspecciones.php` - Función cambiarEstadoHabitacion() mejorada

## Próximos pasos
1. Ejecuta test manual para verificar XML
2. Revisa logs para confirmar respuesta de OPERA
3. Si falla, comparte el contenido de `cambiar_estado_response.xml` para debuggear
