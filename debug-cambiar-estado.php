<?php
/**
 * Debug: Ver exactamente qué XML se genera para cambiar estado
 */

// Simular configuración de OPERA
$cfg = [
    'chain_code' => 'TESTCHAIN',
    'hotel_code' => 'TESTHOTEL'
];

// Incluir builder
require_once __DIR__ . '/ops/build_update_housekeeping_room_status_xml.php';

echo "=== TEST: Generar XML para cambiar HouseKeepingStatus ===\n\n";

$testCases = [
    ['habitacion' => '101', 'estado' => 'disponible', 'hkStatus' => 'VAC'],
    ['habitacion' => '102', 'estado' => 'ocupada', 'hkStatus' => 'OCC'],
];

foreach ($testCases as $test) {
    echo "Test: Habitación {$test['habitacion']} -> {$test['estado']} (HKStatus: {$test['hkStatus']})\n";
    echo str_repeat("-", 60) . "\n";
    
    $params = [
        'RoomNumber' => $test['habitacion'],
        'HKStatus' => 'CL',              // RoomStatus: CLEAN
        'HKStatusValue' => $test['hkStatus'] // HKStatus: VAC o OCC
    ];
    
    try {
        $xml = buildUpdateHouseKeepingRoomStatusRequest($cfg, $params);
        
        // Formatear XML para mejor lectura
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        if (@$dom->loadXML($xml)) {
            echo $dom->saveXML();
        } else {
            echo $xml;
        }
    } catch (Exception $e) {
        echo "ERROR: " . $e->getMessage();
    }
    
    echo "\n\n";
}

// Guardar para referencia
$logDir = __DIR__ . '/logs/';
if (!is_dir($logDir)) @mkdir($logDir, 0777, true);

echo "\n✓ XML de test guardado en logs/cambiar_estado_xml_test.log\n";
?>
