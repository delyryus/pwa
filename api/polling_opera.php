<?php
/**
 * polling_opera.php
 * Script de polling automático que consulta Opera cada 30 segundos
 * Busca nuevos tickets de mantenimiento y asignaciones
 * 
 * Uso: php polling_opera.php
 * Para ejecutar en background (Windows): start /B php polling_opera.php
 * Para ejecutar en background (Linux): php polling_opera.php &
 * Para ejecutar como servicio: crear tarea programada del SO
 */

// Configuración CLI
if (php_sapi_name() !== 'cli' && php_sapi_name() !== 'cli-server') {
    die("Este script debe ejecutarse desde línea de comandos.\n");
}

// Configuración de error
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(0); // Sin límite de tiempo

// Requires
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../api/auto_asignar.php'; // Tiene sendOperaRequest, parseOperaResponse

// ============================================
// INICIALIZACIÓN
// ============================================
$config = Config::getInstance();
$db = Database::getInstance();
$operaConfig = $config->getOperaConfig();

if (!$operaConfig) {
    error_log("ERROR: Configuración OPERA no encontrada", 0);
    die("Configuración OPERA no encontrada\n");
}

echo "[" . date('Y-m-d H:i:s') . "] Iniciando polling Opera...\n";
echo "Intervalo: 30 segundos\n";
echo "Presiona Ctrl+C para detener\n";
echo str_repeat("-", 60) . "\n";

// ============================================
// VARIABLES DE CONTROL
// ============================================
$estadoAnterior = [];
$pollingCount = 0;

// ============================================
// LOOP PRINCIPAL
// ============================================
while (true) {
    $timestamp = date('Y-m-d H:i:s');
    $pollingCount++;
    
    try {
        echo "\n[$timestamp] Poll #$pollingCount\n";
        
        // ========== 1. CONSULTAR HABITACIONES SUCIAS ==========
        try {
            $habitaciones = obtenerHabitacionesOperaPolling($operaConfig);
            $countSucias = count($habitaciones);
            
            if ($countSucias > 0) {
                echo "  ✓ Habitaciones sucias encontradas: $countSucias\n";
                
                // Comparar con estado anterior
                $habitacionesNuevas = detectarHabitacionesNuevas($habitaciones, $estadoAnterior['habitaciones'] ?? []);
                if (!empty($habitacionesNuevas)) {
                    echo "  ⚠ NUEVAS habitaciones: " . count($habitacionesNuevas) . "\n";
                    foreach ($habitacionesNuevas as $hab) {
                        echo "    - Habitación: {$hab['roomNumber']}, Estado: {$hab['roomStatus']}\n";
                    }
                    
                    // Notificar a supervisores
                    notificarNuevasHabitaciones($habitacionesNuevas, $db);
                }
                
                $estadoAnterior['habitaciones'] = $habitaciones;
            } else {
                echo "  ℹ Ninguna habitación sucia\n";
            }
        } catch (Exception $e) {
            echo "  ✗ Error al obtener habitaciones: " . $e->getMessage() . "\n";
        }
        
        // ========== 2. CONSULTAR TICKETS DE MANTENIMIENTO ==========
        try {
            $tickets = obtenerTicketsMantenimientoOpera($operaConfig);
            $countTickets = count($tickets);
            
            if ($countTickets > 0) {
                echo "  ✓ Tickets de mantenimiento: $countTickets\n";
                
                // Comparar con estado anterior
                $ticketsNuevos = detectarTicketsNuevos($tickets, $estadoAnterior['tickets'] ?? []);
                if (!empty($ticketsNuevos)) {
                    echo "  ⚠ NUEVOS tickets: " . count($ticketsNuevos) . "\n";
                    foreach ($ticketsNuevos as $ticket) {
                        echo "    - Ticket: {$ticket['id']}, Tipo: {$ticket['type']}, Piso: {$ticket['floor']}\n";
                    }
                    
                    // Guardar tickets en BD y notificar
                    guardarTicketsNuevos($ticketsNuevos, $db, $operaConfig);
                    notificarNuevosTickets($ticketsNuevos, $db);
                }
                
                $estadoAnterior['tickets'] = $tickets;
            } else {
                echo "  ℹ Ningún ticket de mantenimiento\n";
            }
        } catch (Exception $e) {
            echo "  ✗ Error al obtener tickets: " . $e->getMessage() . "\n";
        }
        
        // ========== 3. SYNC CON BD LOCAL ==========
        try {
            sincronizarEstadoOpera($db);
            echo "  ✓ Sincronización con BD completada\n";
        } catch (Exception $e) {
            echo "  ✗ Error en sincronización BD: " . $e->getMessage() . "\n";
        }
        
    } catch (Exception $e) {
        error_log("ERROR en polling: " . $e->getMessage(), 0);
        echo "  ✗ Error general: " . $e->getMessage() . "\n";
    }
    
    // ========== ESPERAR 30 SEGUNDOS ==========
    echo "  Esperando 30 segundos...\n";
    sleep(30);
}

// ============================================
// FUNCIONES AUXILIARES
// ============================================

/**
 * Obtener habitaciones sucias desde Opera
 */
function obtenerHabitacionesOperaPolling($operaConfig) {
    $chain = htmlspecialchars($operaConfig['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($operaConfig['hotel_code'], ENT_XML1);
    
    $bodyXml = '<FetchHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">'
             . "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />"
             . '<Criteria/>'
             . '</FetchHouseKeepingRoomStatusRequest>';
    
    $response = sendOperaRequest($operaConfig, $bodyXml);
    
    if (!$response['success']) {
        throw new Exception('Error HTTP ' . $response['http_code']);
    }
    
    $rooms = parseOperaResponse($response['raw']);
    
    // Filtrar solo sucias
    return array_filter($rooms, function($room) {
        return strtoupper($room['roomStatus'] ?? '') === 'DIRTY' || strtoupper($room['roomStatus'] ?? '') === 'DI';
    });
}

/**
 * Obtener tickets de mantenimiento desde Opera
 */
function obtenerTicketsMantenimientoOpera($operaConfig) {
    $chain = htmlspecialchars($operaConfig['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($operaConfig['hotel_code'], ENT_XML1);
    
    // SOAP request para mantenimiento (puede variar según versión Opera)
    $bodyXml = '<FetchMaintenanceRequesRequest xmlns="http://webservices.micros.com/ows/5.1/Maintenance.wsdl">'
             . "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />"
             . '<RequestStatuses>'
             . '  <RequestStatus>NEW</RequestStatus>'
             . '</RequestStatuses>'
             . '</FetchMaintenanceRequesRequest>';
    
    try {
        $response = sendOperaRequest($operaConfig, $bodyXml);
        
        if (!$response['success']) {
            throw new Exception('Error HTTP ' . $response['http_code']);
        }
        
        return parseMaintenanceResponse($response['raw']);
    } catch (Exception $e) {
        // Si no se puede obtener de Opera, retornar array vacío
        error_log("No se pudieron obtener tickets de mantenimiento: " . $e->getMessage());
        return [];
    }
}

/**
 * Parsear respuesta de tickets de mantenimiento
 */
function parseMaintenanceResponse($xmlString) {
    $tickets = [];
    
    try {
        $dom = new DOMDocument();
        @$dom->loadXML($xmlString);
        
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('m', 'http://webservices.micros.com/ows/5.1/Maintenance.wsdl');
        
        $maintenanceReqs = $xpath->query('//m:MaintenanceRequest');
        
        foreach ($maintenanceReqs as $req) {
            $getAttr = function($path, $default = '') use ($xpath, $req) {
                $nodes = $xpath->query($path, $req);
                return ($nodes->length > 0) ? $nodes->item(0)->nodeValue : $default;
            };
            
            $tickets[] = [
                'id' => $getAttr('@ID'),
                'roomNumber' => $getAttr('@RoomNumber'),
                'type' => $getAttr('@Type'),
                'description' => $getAttr('m:Description'),
                'floor' => $getAttr('@Floor'),
                'status' => $getAttr('@Status'),
                'createdDate' => $getAttr('@CreatedDate'),
            ];
        }
    } catch (Exception $e) {
        error_log("Error parseando mantenimiento: " . $e->getMessage());
    }
    
    return $tickets;
}

/**
 * Detectar habitaciones nuevas comparando con estado anterior
 */
function detectarHabitacionesNuevas($habitacionesActuales, $habitacionesAnteriores) {
    $habitacionesAntIds = array_map(function($h) { return $h['roomNumber']; }, $habitacionesAnteriores);
    
    return array_filter($habitacionesActuales, function($h) use ($habitacionesAntIds) {
        return !in_array($h['roomNumber'], $habitacionesAntIds);
    });
}

/**
 * Detectar tickets nuevos comparando con estado anterior
 */
function detectarTicketsNuevos($ticketsActuales, $ticketsAnteriores) {
    $ticketsAntIds = array_map(function($t) { return $t['id']; }, $ticketsAnteriores);
    
    return array_filter($ticketsActuales, function($t) use ($ticketsAntIds) {
        return !in_array($t['id'], $ticketsAntIds);
    });
}

/**
 * Guardar nuevos tickets en BD
 */
function guardarTicketsNuevos($ticketsNuevos, &$db, $operaConfig) {
    foreach ($ticketsNuevos as $ticket) {
        $db->execute(
            "INSERT IGNORE INTO mis_tickets (
                numero_ticket, habitacion, tipo, descripcion, estado, piso, opera_id, fecha_creacion
            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $ticket['id'] ?? '',
                $ticket['roomNumber'] ?? '',
                $ticket['type'] ?? 'GENERAL',
                $ticket['description'] ?? '',
                $ticket['status'] ?? 'ABIERTO',
                $ticket['floor'] ?? '',
                $ticket['id'] ?? ''
            ]
        );
    }
}

/**
 * Notificar nuevas habitaciones a supervisores
 */
function notificarNuevasHabitaciones($habitacionesNuevas, &$db) {
    try {
        // Obtener supervisores activos
        $supervisores = $db->fetchAll(
            "SELECT id, nombre, correo FROM usuarios 
             WHERE rol IN ('supervisor', 'admin') AND activo = 1"
        );
        
        foreach ($supervisores as $sup) {
            // Aquí puedes enviar notificaciones push, email, etc.
            // Por ahora solo registramos en log
            error_log("Notificación a supervisor {$sup['nombre']}: " . count($habitacionesNuevas) . " habitaciones nuevas");
        }
    } catch (Exception $e) {
        error_log("Error notificando habitaciones: " . $e->getMessage());
    }
}

/**
 * Notificar nuevos tickets a supervisores
 */
function notificarNuevosTickets($ticketsNuevos, &$db) {
    try {
        $supervisores = $db->fetchAll(
            "SELECT id, nombre, correo FROM usuarios 
             WHERE rol IN ('supervisor', 'admin') AND activo = 1"
        );
        
        foreach ($supervisores as $sup) {
            error_log("Notificación a supervisor {$sup['nombre']}: " . count($ticketsNuevos) . " tickets nuevos");
        }
    } catch (Exception $e) {
        error_log("Error notificando tickets: " . $e->getMessage());
    }
}

/**
 * Sincronizar estado con BD local
 */
function sincronizarEstadoOpera(&$db) {
    try {
        // Registrar cada polling en tabla de auditoría
        $db->execute(
            "INSERT INTO audit_polling (tipo_evento, cantidad_registros, fecha_sync)
             VALUES (?, ?, NOW())",
            ['POLLING_EJECUTADO', 1]
        );
    } catch (Exception $e) {
        // Tabla puede no existir, ignorar
    }
}
