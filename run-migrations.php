<?php
/**
 * run-migrations.php - Ejecutar migraciones SQL
 * Uso: Acceder a http://localhost/viaggio/run-migrations.php
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Database.php';

// Validar que sea acceso local o administrador autenticado
$auth = Auth::getInstance();
$isLocal = in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', 'localhost', '::1']);
$isAdmin = $auth->isAuthenticated() && $auth->isAdmin();

if (!$isLocal && !$isAdmin) {
    http_response_code(403);
    die('Acceso denegado');
}

$db = Database::getInstance();
$migrationsDir = __DIR__ . '/migrations';

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>Ejecutar Migraciones</title>
    <style>
        body { font-family: Arial; max-width: 800px; margin: 20px auto; }
        .success { color: green; background: #efe; padding: 10px; margin: 5px 0; border-radius: 3px; }
        .error { color: red; background: #fee; padding: 10px; margin: 5px 0; border-radius: 3px; }
        .info { color: blue; background: #eef; padding: 10px; margin: 5px 0; border-radius: 3px; }
        pre { background: #f5f5f5; padding: 10px; overflow-x: auto; }
    </style>
</head>
<body>
    <h1>Ejecutar Migraciones</h1>";

if (!is_dir($migrationsDir)) {
    echo "<div class='error'>Directorio de migraciones no encontrado: $migrationsDir</div>";
    exit;
}

$files = scandir($migrationsDir);
$sqlFiles = array_filter($files, fn($f) => substr($f, -4) === '.sql');

if (empty($sqlFiles)) {
    echo "<div class='info'>No hay migraciones por ejecutar</div>";
    exit;
}

foreach ($sqlFiles as $file) {
    $path = $migrationsDir . '/' . $file;
    echo "<h3>Ejecutando: $file</h3>";
    
    try {
        $sql = file_get_contents($path);
        
        // Dividir por punto y coma, pero respetando comentarios
        $statements = array_filter(
            array_map('trim', preg_split('/;(?=(?:[^\']*\'[^\']*\')*[^\']*$)/', $sql)),
            fn($s) => !empty($s) && !preg_match('/^\s*--/', $s)
        );
        
        foreach ($statements as $stmt) {
            if (!empty(trim($stmt))) {
                echo "<pre>" . htmlspecialchars($stmt) . "</pre>";
                $db->execute($stmt);
                echo "<div class='success'>✓ Ejecutado</div>";
            }
        }
        
    } catch (Exception $e) {
        echo "<div class='error'>✗ Error: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

echo "
    <h3>Completado</h3>
    <p><a href='reporte_mantenimiento.php'>Volver al reporte de mantenimiento</a></p>
</body>
</html>";
