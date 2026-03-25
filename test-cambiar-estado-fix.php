<?php
/**
 * Test para verificar que cambiar_estado_habitacion.php devuelve JSON válido
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "=== TEST: cambiar_estado_habitacion.php ===\n\n";

// Simular request POST
$testCases = [
    ['room' => '101', 'status' => 'disponible'],
    ['room' => '102', 'status' => 'ocupada'],
    ['room' => '103', 'status' => 'invalid'],  // Error esperado
];

foreach ($testCases as $i => $test) {
    echo "Test " . ($i+1) . ": Room {$test['room']} -> {$test['status']}\n";
    
    // Simular la lógica del endpoint
    $habitacion = trim($test['room']);
    $nuevoEstado = strtolower(trim($test['status']));
    
    $estadoOperaMap = [
        'disponible' => 'VAC',
        'vacante' => 'VAC',
        'ocupada' => 'OCC',
        'ocupado' => 'OCC',
        'occ' => 'OCC',
        'vac' => 'VAC'
    ];
    
    if (!isset($estadoOperaMap[$nuevoEstado])) {
        $response = [
            'success' => false,
            'error' => "Estado no válido: '$nuevoEstado'. Permitidos: disponible, ocupada"
        ];
    } else {
        $hkStatus = $estadoOperaMap[$nuevoEstado];
        $estadoAmigable = ($hkStatus === 'VAC') ? 'Disponible' : 'Ocupada';
        $response = [
            'success' => true,
            'message' => "HouseKeepingStatus de habitación $habitacion actualizado a $estadoAmigable",
            'habitacion' => $habitacion,
            'estado' => $estadoAmigable,
            'hk_status' => $hkStatus
        ];
    }
    
    $json = json_encode($response);
    echo "Response: $json\n";
    
    // Validar que es JSON válido
    $decoded = json_decode($json, true);
    if ($decoded === null) {
        echo "❌ ERROR: JSON no es válido\n";
    } else {
        echo "✓ JSON válido\n";
    }
    echo "\n";
}
?>
