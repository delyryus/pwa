<?php
/**
 * Script para ejecutar el schema de auditoría
 */

require 'includes/Database.php';

$db = Database::getInstance();

// Leer el archivo SQL
$sql_content = file_get_contents('schema_auditoria.sql');

// Dividir en statements y ejecutar
$statements = array_filter(
    array_map(
        function($stmt) {
            $cleaned = trim($stmt);
            // Remover comentarios de línea
            $lines = explode("\n", $cleaned);
            $filtered = array_filter($lines, function($line) {
                $trimmed = trim($line);
                return !empty($trimmed) && !str_starts_with($trimmed, '--');
            });
            return trim(implode("\n", $filtered));
        },
        explode(';', $sql_content)
    ),
    fn($s) => !empty($s)
);

echo "Ejecutando " . count($statements) . " sentencias SQL...\n\n";

$errors = [];
$successful = 0;

foreach ($statements as $i => $stmt) {
    try {
        $db->query($stmt);
        $successful++;
        echo "[✓] Sentencia " . ($i + 1) . " ejecutada\n";
    } catch (Exception $e) {
        $errors[] = "Sentencia " . ($i + 1) . ": " . $e->getMessage();
        echo "[✗] Error en sentencia " . ($i + 1) . "\n";
    }
}

echo "\n" . str_repeat("=", 50) . "\n";
echo "Resultados:\n";
echo "- Exitosas: $successful\n";
echo "- Errores: " . count($errors) . "\n";

if (!empty($errors)) {
    echo "\nDetalles de errores:\n";
    foreach ($errors as $error) {
        echo "  - " . $error . "\n";
    }
} else {
    echo "\n✓ Schema de auditoría ejecutado exitosamente!\n";
}
?>
