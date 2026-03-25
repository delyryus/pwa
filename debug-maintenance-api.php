<?php
/**
 * Debug script para prueba de /api/maintenance_action.php
 */

// Simular POST con la info que va desde maintenance.php
echo "=== DEBUG MAINTENANCE API ===\n\n";

// Incluir archivos necesarios
try {
    require_once __DIR__ . '/includes/Auth.php';
    require_once __DIR__ . '/includes/Database.php';
    
    echo "✓ Auth.php incluido\n";
    echo "✓ Database.php incluido\n";
    
    // Verificar clases
    echo "✓ Auth class exists: " . (class_exists('Auth') ? 'SI' : 'NO') . "\n";
    echo "✓ Database class exists: " . (class_exists('Database') ? 'SI' : 'NO') . "\n";
    
    // Verificar método getInstance
    if (class_exists('Auth')) {
        echo "✓ Auth::getInstance método existe: " . (method_exists('Auth', 'getInstance') ? 'SI' : 'NO') . "\n";
    }
    
    if (class_exists('Database')) {
        echo "✓ Database::getInstance método existe: " . (method_exists('Database', 'getInstance') ? 'SI' : 'NO') . "\n";
    }
    
    // Probar función enviarNotificacionTecnicoPolling
    $testDb = Database::getInstance();
    echo "✓ Database instance obtenida\n";
    
    // Verificar si la tabla existe
    $tables = $testDb->fetchAll("SELECT name FROM sqlite_master WHERE type='table'");
    echo "✓ Tablas en base de datos: " . count($tables) . "\n";
    
    foreach ($tables as $t) {
        if (strpos($t['name'], 'maintenance') !== false || strpos($t['name'], 'tecnico') !== false) {
            echo "  - " . $t['name'] . "\n";
        }
    }
    
    echo "\n✅ Todas las inclusiones y clases existen\n";
    
} catch (Exception $e) {
    echo "❌ ERROR: " . $e->getMessage() . "\n";
    echo "   Archivo: " . $e->getFile() . "\n";
    echo "   Línea: " . $e->getLine() . "\n";
}
?>
