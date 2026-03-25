<?php
/**
 * Verificar estructura de tabla asignaciones
 */

require_once __DIR__ . '/includes/Database.php';

$db = Database::getInstance();
$connection = $db->getConnection();

try {
    echo "=== Estructura de tabla asignaciones ===\n\n";
    
    $result = $connection->query("DESCRIBE asignaciones");
    $columns = $result->fetchAll();
    
    foreach ($columns as $col) {
        echo $col['Field'] . " (" . $col['Type'] . ") - " . ($col['Null'] == 'YES' ? 'NULL' : 'NOT NULL') . "\n";
    }
    
    echo "\n\n=== Campos verificados ===\n";
    echo "notas: " . (in_array('notas', array_map(fn($c) => $c['Field'], $columns)) ? '✓ Existe' : '✗ NO existe') . "\n";
    echo "comentario_camarista: " . (in_array('comentario_camarista', array_map(fn($c) => $c['Field'], $columns)) ? '✓ Existe' : '✗ NO existe') . "\n";
    echo "comentarios_internos: " . (in_array('comentarios_internos', array_map(fn($c) => $c['Field'], $columns)) ? '✓ Existe' : '✗ NO existe') . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
