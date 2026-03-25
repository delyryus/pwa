<?php
/**
 * Test directo de /api/maintenance_action.php
 */

// Iniciar sesión ANTES de incluir
session_start();

require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Database.php';

// Simular autenticación
$_SESSION['usuario_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['nombre'] = 'Administrador';
$_SESSION['rol_id'] = 1;

// Simular POST data
$_POST['action'] = 'create';
$_POST['room'] = '101';
$_POST['code'] = 'PLUMERIA';
$_POST['remarks'] = 'Test desde CLI';
$_POST['tecnico_id'] = null;
$_POST['prioridad'] = 'MEDIA';

// Cambiar request method
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';

echo "=== TEST DIRECTO API MAINTENANCE ===\n\n";

try {
    // Capturar salida
    ob_start();
    include __DIR__ . '/api/maintenance_action.php';
    $output = ob_get_clean();
    
    echo "RESPUESTA SERVIDOR:\n";
    echo $output . "\n\n";
    
    // Intentar parsear como JSON
    $data = json_decode($output, true);
    if ($data) {
        echo "✓ JSON válido\n";
        echo "  - success: " . ($data['success'] ? 'SI' : 'NO') . "\n";
        if (isset($data['error'])) {
            echo "  - error: " . $data['error'] . "\n";
        }
        if (isset($data['message'])) {
            echo "  - message: " . $data['message'] . "\n";
        }
    } else {
        echo "❌ NO es JSON válido\n";
        echo "Primeros 200 caracteres: " . substr($output, 0, 200) . "\n";
    }
    
} catch (Exception $e) {
    echo "❌ Excepción: " . $e->getMessage() . "\n";
    echo "   " . $e->getFile() . ":" . $e->getLine() . "\n";
}
?>
