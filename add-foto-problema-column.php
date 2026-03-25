<?php
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';

$db = Database::getInstance();

try {
    // Verificar si columna existe
    $columns = $db->fetchAll("DESCRIBE room_maintenance");
    $columnNames = array_column($columns, 'Field');
    
    if (!in_array('foto_problema', $columnNames)) {
        // Agregar columna
        $db->execute("ALTER TABLE room_maintenance ADD COLUMN foto_problema VARCHAR(255) COLLATE utf8mb4_unicode_ci COMMENT 'Nombre del archivo de foto del problema'");
        echo "✅ Columna 'foto_problema' agregada correctamente\n";
    } else {
        echo "✓ Columna 'foto_problema' ya existe\n";
    }
    
    // Verificación final
    $columns = $db->fetchAll("DESCRIBE room_maintenance");
    $exists = in_array('foto_problema', array_column($columns, 'Field'));
    echo "✓ Verificación final - Columna existe: " . ($exists ? 'SI' : 'NO') . "\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>
