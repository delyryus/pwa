<?php
/**
 * Check estructura de room_maintenance
 */

require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';

$db = Database::getInstance();

try {
    // Verificar columnas de la tabla
    $columns = $db->fetchAll("DESCRIBE room_maintenance");
    
    echo "=== ESTRUCTURA room_maintenance ===\n";
    foreach ($columns as $col) {
        echo sprintf("%20s | %15s | %10s | %10s\n", 
            $col['Field'], 
            $col['Type'], 
            $col['Null'], 
            $col['Key']);
    }
    
    echo "\n✓ Columna 'foto_problema' existe: " . 
        (in_array('foto_problema', array_column($columns, 'Field')) ? 'SI' : 'NO') . "\n";
    
    // Verificar contenido de room_maintenance
    $count = $db->fetchOne("SELECT COUNT(*) as cnt FROM room_maintenance");
    echo "✓ Registros en room_maintenance: " . $count['cnt'] . "\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>
