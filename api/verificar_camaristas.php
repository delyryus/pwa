<?php
require_once __DIR__ . '/../includes/Database.php';

$db = Database::getInstance();

echo "=== ESTRUCTURA TABLA CAMARISTAS ===\n\n";

try {
    $columns = $db->fetchAll("SHOW COLUMNS FROM camaristas");
    
    echo "Columnas encontradas:\n";
    foreach ($columns as $col) {
        echo "  - " . $col['Field'] . " (" . $col['Type'] . ")\n";
    }
    
    echo "\n=== DATOS DE EJEMPLO ===\n\n";
    $camaristas = $db->fetchAll("SELECT * FROM camaristas LIMIT 2");
    
    if (!empty($camaristas)) {
        echo "Primera camarista:\n";
        foreach ($camaristas[0] as $key => $value) {
            echo "  $key => $value\n";
        }
    }
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage();
}